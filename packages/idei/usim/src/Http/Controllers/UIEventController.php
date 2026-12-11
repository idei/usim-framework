<?php

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Listeners\UsimEventDispatcher;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\Support\UIStateManager;
use Idei\Usim\UIChangesCollector;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// use Illuminate\Support\Facades\Log;

/**
 * UI Event Controller
 *
 * Handles UI component events from the frontend.
 * Uses reflection to dynamically route events to screen methods
 * based on component ID and action name.
 *
 * Flow:
 * 1. Receive event from frontend (component_id, event, action, parameters)
 * 2. Resolve screen class from component ID using UIIdGenerator
 * 3. Convert action name to method name (snake_case → onPascalCase)
 * 4. Invoke method via reflection
 * 5. Return response (success/error + optional UI updates)
 */
class UIEventController extends Controller
{
    public function __construct(
        protected UIChangesCollector $uiChanges
    ) {}

    /**
     * Handle UI component event
     */
    public function handleEvent(Request $request): JsonResponse
    {
        $this->uiChanges->reset();
        $incomingStorage = $this->normalizeArray($request->input('storage', []));
        $validated = $this->validateEventRequest($request);

        $componentId = (int) $validated['component_id'];
        $action = $validated['action'];
        $parameters = $validated['parameters'] ?? [];
        $bodyQueryParams = $this->normalizeArray($request->input('query_params', []));
        $reservedKeys = ['storage'];
        $urlQueryParams = array_diff_key($request->query(), array_flip($reservedKeys));
        $queryParams = array_merge($bodyQueryParams, $urlQueryParams);

        try {
            $callerScreenId = $this->extractCallerScreenId($parameters);
            /** @var class-string<Screen>|null $screenClass */
            $screenClass = $this->resolveScreenClass($componentId, $callerScreenId);

            if (! $screenClass) {
                return $this->screenNotFoundResponse();
            }

            $access = $screenClass::checkAccess();
            if (! $access['allowed']) {
                return $this->accessDeniedResponse($access);
            }

            $screen = Screen::make($screenClass);

            $method = $this->resolveActionHandler($screen, $action, $componentId);
            if ($method === null) {
                // If this screen is an active modal that does not implement the action,
                // fall back to the caller screen if the caller implements the action.
                $modalStack = UIStateManager::getClientActiveModalStack();
                foreach (array_reverse($modalStack) as $modalMeta) {
                    if ($modalMeta['modal_class'] === $screenClass && ! empty($modalMeta['caller_screen_class'])) {
                        $callerClass = $modalMeta['caller_screen_class'];
                        if (class_exists($callerClass) && is_a($callerClass, Screen::class, true)) {
                            $callerScreen = Screen::make($callerClass);
                            $callerMethod = $this->resolveActionHandler($callerScreen, $action, $componentId);
                            if ($callerMethod !== null) {
                                $screen = $callerScreen;
                                $screenClass = $callerClass;
                                $method = $callerMethod;
                                break;
                            }
                        }
                    }
                }
            }

            if ($method === null) {
                return $this->actionNotImplementedResponse($action);
            }

            UsimEventDispatcher::beginDeferredProcessing();

            try {
                $screen->handleAction(
                    method: $method,
                    parameters: $parameters,
                    incomingStorage: $incomingStorage,
                    queryParams: $queryParams,
                    triggerComponentId: $componentId
                );

                UsimEventDispatcher::endDeferredProcessing();
                UsimEventDispatcher::flushQueuedEvents();
            } finally {
                UsimEventDispatcher::resetRequestState();
                if (class_exists(\Idei\Usim\Layout\AbstractLayout::class)) {
                    \Idei\Usim\Layout\AbstractLayout::setCurrent(null);
                }
            }

            $changes = $this->uiChanges->all();

            // Log::info('UI Event handled', [json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]);

            return response()->json($changes);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (AuthorizationException $exception) {
            return response()->json([
                'error' => $exception->getMessage() ?: 'Access denied',
            ], 403);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->internalErrorResponse($exception);
        }
    }

    /**
     * @return array{
     *     component_id: int|string,
     *     event: string,
     *     action: string,
     *     parameters?: array<string, mixed>
     * }
     */
    private function validateEventRequest(Request $request): array
    {
        $request->validate([
            'component_id' => 'required|integer',
            'event' => 'required|string',
            'action' => 'required|string',
            'parameters' => 'array',
            'query_params' => 'sometimes|array',
        ]);

        $validated = [
            'component_id' => $request->integer('component_id'),
            'event' => $request->string('event')->toString(),
            'action' => $request->string('action')->toString(),
        ];

        if ($request->has('parameters')) {
            $validated['parameters'] = $this->normalizeArray($request->input('parameters'));
        }

        return $validated;
    }

    /** @param array<string, mixed> $parameters */
    private function extractCallerScreenId(array &$parameters): ?int
    {
        // Backward-compatible: prefer _caller_screen_id, fallback to legacy _caller_service_id.
        $callerScreenId = $parameters['_caller_screen_id'] ?? $parameters['_caller_service_id'] ?? null;

        if (isset($parameters['_caller_screen_id'])) {
            unset($parameters['_caller_screen_id']);
        }
        if (isset($parameters['_caller_service_id'])) {
            unset($parameters['_caller_service_id']);
        }

        return $this->normalizeNullableInt($callerScreenId);
    }

    /**
     * @return class-string<Screen>|null
     */
    private function resolveScreenClass(int $componentId, ?int $callerScreenId): ?string
    {
        $context = null;

        if ($callerScreenId !== null) {
            $context = UIIdGenerator::getContextFromId($callerScreenId);
        } else {
            $context = UIIdGenerator::getContextFromId($componentId);
        }

        return is_string($context) && is_a($context, Screen::class, true) ? $context : null;
    }

    private function screenNotFoundResponse(): JsonResponse
    {
        return response()->json([
            'error' => 'Screen not found for this component',
        ], 404);
    }

    private function actionNotImplementedResponse(string $action): JsonResponse
    {
        return response()->json([
            'error' => "Action '{$action}' not implemented",
        ], 404);
    }

    /** @param array<string, mixed> $access */
    private function accessDeniedResponse(array $access): JsonResponse
    {
        $action = $access['action'];
        $params = $this->normalizeArray($access['params'] ?? []);
        $response = [];

        if ($action === 'abort') {
            $response['abort'] = [
                'code' => $this->normalizeInt($params['code'] ?? 0),
                'message' => $this->normalizeString($params['message'] ?? ''),
            ];
        } elseif ($action === 'toast') {
            $response['toast'] = [
                'message' => $this->normalizeString($params['message'] ?? ''),
                'type' => $this->normalizeString($params['type'] ?? 'warning', 'warning'),
            ];
        } elseif ($action === 'redirect') {
            $response['redirect'] = $this->normalizeString($params['url'] ?? '');
        } else {
            $response['error'] = 'Access denied';
        }

        return response()->json($response);
    }

    private function internalErrorResponse(\Throwable $exception): JsonResponse
    {
        return response()->json([
            'error' => 'Internal server error',
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'message' => config('app.debug') ? $exception->getMessage() : null,
            'trace' => config('app.debug') ? $exception->getTraceAsString() : null,
        ], 500);
    }

    private function resolveActionHandler(Screen $screen, string $action, ?int $componentId = null): ?string
    {
        $method = $this->actionToMethodName($action);

        if (method_exists($screen, $method)) {
            return $method;
        }

        if (method_exists($screen, $action)) {
            return $action;
        }

        $camel = Str::camel($action);
        if (method_exists($screen, $camel)) {
            return $camel;
        }

        $legacyMethod = 'on'.Str::studly($action);
        if (method_exists($screen, $legacyMethod)) {
            return $legacyMethod;
        }

        if (Screen::getLifecycleOrchestrator()->supportsComponentHandler($screen, $componentId, $action, queryOnly: false)) {
            return $action;
        }

        return null;
    }

    /**
     * Convert action name to method name
     *
     * Convention: snake_case → onPascalCase
     * Examples:
     * - test_action → onTestAction
     * - on_plain_saved → onPlainSaved
     * - submit_form → onSubmitForm
     * - cancel_form → onCancelForm
     * - open_settings → onOpenSettings
     *
     * @param  string  $action  Action name
     * @return string Method name in onPascalCase format
     */
    private function actionToMethodName(string $action): string
    {
        return Screen::actionToMethodName($action);
    }

    /** @return array<string, mixed> */
    private function normalizeArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function normalizeInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) || is_float($value) || is_bool($value)) {
            return (int) $value;
        }

        return 0;
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) || is_float($value) || is_bool($value)) {
            return (int) $value;
        }

        return null;
    }

    private function normalizeString(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }

        return $default;
    }
}
