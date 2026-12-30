<?php

declare(strict_types=1);

namespace Idei\Usim\DTOs;

use DateTimeZone;
use Idei\Usim\Enums\InputMode;
use Idei\Usim\Enums\Orientation;
use Idei\Usim\Enums\ViewportSizeClass;

/**
 * Immutable request-scoped snapshot of the client's semantic viewport, input modality,
 * locale/timezone hints, and passive hardware capabilities.
 *
 * Parsed defensively from the `X-USIM-Client-Context` HTTP header (plain JSON or `b64:<base64>`).
 */
final readonly class ClientContext
{
    public const string HEADER_NAME = 'X-USIM-Client-Context';

    public const int MAX_HEADER_BYTES = 4096;

    /** @var list<string> */
    public const array VALID_DIMENSIONS = [
        'platform',
        'width_class',
        'height_class',
        'orientation',
        'input_mode',
    ];

    /**
     * @param  array<string, scalar|null>  $capabilities
     * @param  array<string, bool>  $hardware
     */
    public function __construct(
        public string $platform = 'web',
        public ViewportSizeClass $widthClass = ViewportSizeClass::EXPANDED,
        public ViewportSizeClass $heightClass = ViewportSizeClass::MEDIUM,
        public Orientation $orientation = Orientation::LANDSCAPE,
        public InputMode $inputMode = InputMode::POINTER,
        public ?string $locale = null,
        public ?string $timezone = null,
        public array $capabilities = [],
        public array $hardware = [],
    ) {}

    public static function default(): self
    {
        return new self;
    }

    public static function fromHeader(?string $rawHeader): self
    {
        if ($rawHeader === null) {
            return self::default();
        }

        $trimmed = trim($rawHeader);
        if ($trimmed === '' || $trimmed === 'null' || $trimmed === 'undefined' || strlen($trimmed) > self::MAX_HEADER_BYTES) {
            return self::default();
        }

        if (str_starts_with($trimmed, 'b64:')) {
            $decoded = base64_decode(substr($trimmed, 4), true);
            if ($decoded === false || strlen($decoded) > self::MAX_HEADER_BYTES) {
                return self::default();
            }
            $trimmed = $decoded;
        }

        $parsed = json_decode($trimmed, true);
        if (! is_array($parsed)) {
            return self::default();
        }

        /** @var array<string, mixed> $parsed */
        return self::fromArray($parsed);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $platform = self::sanitizePlatform($data['platform'] ?? null);

        $rawWidth = $data['width_class'] ?? $data['viewport_class'] ?? null;
        $widthClass = is_string($rawWidth)
            ? (ViewportSizeClass::tryFrom(strtolower(trim($rawWidth))) ?? ViewportSizeClass::EXPANDED)
            : ViewportSizeClass::EXPANDED;

        $rawHeight = $data['height_class'] ?? null;
        $heightClass = is_string($rawHeight)
            ? (ViewportSizeClass::tryFrom(strtolower(trim($rawHeight))) ?? ViewportSizeClass::MEDIUM)
            : ViewportSizeClass::MEDIUM;

        $rawOrientation = $data['orientation'] ?? null;
        $orientation = is_string($rawOrientation)
            ? (Orientation::tryFrom(strtolower(trim($rawOrientation))) ?? Orientation::LANDSCAPE)
            : Orientation::LANDSCAPE;

        $rawInputMode = $data['input_mode'] ?? null;
        $inputMode = is_string($rawInputMode)
            ? (InputMode::tryFrom(strtolower(trim($rawInputMode))) ?? InputMode::POINTER)
            : InputMode::POINTER;

        $locale = self::sanitizeLocale($data['locale'] ?? null);
        $timezone = self::sanitizeTimezone($data['timezone'] ?? null);

        [$capabilities, $hardware] = self::sanitizeCapabilities($data['capabilities'] ?? null, $data['hardware'] ?? null);

        return new self(
            platform: $platform,
            widthClass: $widthClass,
            heightClass: $heightClass,
            orientation: $orientation,
            inputMode: $inputMode,
            locale: $locale,
            timezone: $timezone,
            capabilities: $capabilities,
            hardware: $hardware,
        );
    }

    public function isCompactWidth(): bool
    {
        return $this->widthClass === ViewportSizeClass::COMPACT;
    }

    public function isMediumWidth(): bool
    {
        return $this->widthClass === ViewportSizeClass::MEDIUM;
    }

    public function isExpandedWidth(): bool
    {
        return $this->widthClass === ViewportSizeClass::EXPANDED;
    }

    public function isCompactHeight(): bool
    {
        return $this->heightClass === ViewportSizeClass::COMPACT;
    }

    public function isMediumHeight(): bool
    {
        return $this->heightClass === ViewportSizeClass::MEDIUM;
    }

    public function isExpandedHeight(): bool
    {
        return $this->heightClass === ViewportSizeClass::EXPANDED;
    }

    public function isPortrait(): bool
    {
        return $this->orientation === Orientation::PORTRAIT;
    }

    public function isLandscape(): bool
    {
        return $this->orientation === Orientation::LANDSCAPE;
    }

    public function isTouch(): bool
    {
        return $this->inputMode === InputMode::TOUCH;
    }

    public function colorScheme(): ?string
    {
        $scheme = $this->capabilities['color_scheme'] ?? null;
        if (is_string($scheme)) {
            $normalized = strtolower(trim($scheme));
            if ($normalized === 'light' || $normalized === 'dark') {
                return $normalized;
            }
        }

        return null;
    }

    public function prefersReducedMotion(): bool
    {
        return ($this->capabilities['reduced_motion'] ?? false) === true;
    }

    public function prefersHighContrast(): bool
    {
        return ($this->capabilities['high_contrast'] ?? false) === true;
    }

    public function hasHardware(string $capability): bool
    {
        $key = strtolower(trim($capability));

        return $key !== '' && ($this->hardware[$key] ?? false) === true;
    }

    /**
     * Build a deterministic fingerprint string across the requested responsive dimensions.
     *
     * @param  list<string>  $dimensions
     */
    public function fingerprint(array $dimensions = ['width_class', 'height_class', 'orientation']): string
    {
        $normalized = [];
        foreach ($dimensions as $dimension) {
            $key = strtolower(trim($dimension));
            if ($key === 'viewport_class') {
                $key = 'width_class';
            }
            if (in_array($key, self::VALID_DIMENSIONS, true)) {
                $normalized[$key] = true;
            }
        }

        if ($normalized === []) {
            return '';
        }

        ksort($normalized);

        $parts = [];
        foreach (array_keys($normalized) as $dim) {
            $value = match ($dim) {
                'platform' => $this->platform,
                'width_class' => $this->widthClass->value,
                'height_class' => $this->heightClass->value,
                'orientation' => $this->orientation->value,
                'input_mode' => $this->inputMode->value,
                default => '',
            };
            $parts[] = "{$dim}={$value}";
        }

        return implode('|', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $capabilities = $this->capabilities;
        if ($this->hardware !== []) {
            $capabilities['hardware'] = $this->hardware;
        }

        return [
            'platform' => $this->platform,
            'width_class' => $this->widthClass->value,
            'viewport_class' => $this->widthClass->value,
            'height_class' => $this->heightClass->value,
            'orientation' => $this->orientation->value,
            'input_mode' => $this->inputMode->value,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'capabilities' => $capabilities,
        ];
    }

    private static function sanitizePlatform(mixed $raw): string
    {
        if (! is_string($raw)) {
            return 'web';
        }

        $normalized = strtolower(trim($raw));
        if ($normalized === '' || ! preg_match('/^[a-z0-9_-]{1,32}$/', $normalized)) {
            return 'web';
        }

        return $normalized;
    }

    private static function sanitizeLocale(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $normalized = str_replace('_', '-', trim($raw));
        if ($normalized === '' || ! preg_match('/^[a-zA-Z]{2,3}(?:-[a-zA-Z0-9]{2,8}){0,2}$/', $normalized)) {
            return null;
        }

        return strtolower($normalized);
    }

    private static function sanitizeTimezone(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > 64) {
            return null;
        }

        /** @var array<string, true>|null $validTimezonesCache */
        static $validTimezonesCache = null;

        if ($validTimezonesCache === null) {
            $validTimezonesCache = array_fill_keys(DateTimeZone::listIdentifiers(), true);
        }

        return isset($validTimezonesCache[$trimmed]) ? $trimmed : null;
    }

    /**
     * @return array{0: array<string, scalar|null>, 1: array<string, bool>}
     */
    private static function sanitizeCapabilities(mixed $rawCapabilities, mixed $rawTopLevelHardware): array
    {
        $capabilities = [];
        $hardware = [];

        if (is_array($rawCapabilities)) {
            foreach ($rawCapabilities as $key => $value) {
                if (! is_string($key)) {
                    continue;
                }
                $cleanKey = strtolower(trim($key));
                if ($cleanKey === '' || strlen($cleanKey) > 48 || ! preg_match('/^[a-z0-9_]+$/', $cleanKey)) {
                    continue;
                }

                if ($cleanKey === 'hardware') {
                    if (is_array($value)) {
                        $hardware = self::sanitizeHardwareMap($value);
                    }

                    continue;
                }

                if (is_bool($value) || is_int($value) || is_float($value)) {
                    $capabilities[$cleanKey] = $value;
                } elseif (is_string($value)) {
                    $trimmed = trim($value);
                    if (strlen($trimmed) <= 64) {
                        $capabilities[$cleanKey] = $trimmed;
                    }
                }
            }
        }

        if ($hardware === [] && is_array($rawTopLevelHardware)) {
            $hardware = self::sanitizeHardwareMap($rawTopLevelHardware);
        }

        return [$capabilities, $hardware];
    }

    /**
     * @param  array<mixed, mixed>  $raw
     * @return array<string, bool>
     */
    private static function sanitizeHardwareMap(array $raw): array
    {
        $hardware = [];
        foreach ($raw as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            $cleanKey = strtolower(trim($key));
            if ($cleanKey === '' || strlen($cleanKey) > 48 || ! preg_match('/^[a-z0-9_]+$/', $cleanKey)) {
                continue;
            }
            $hardware[$cleanKey] = (bool) $value;
        }

        return $hardware;
    }
}
