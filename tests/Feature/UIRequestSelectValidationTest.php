<?php

declare(strict_types=1);

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\Select;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screen;
use Idei\Usim\Support\UIIdGenerator;
use Idei\Usim\UI;

class SaveSelectValidationTestRequest extends UIRequest
{
    public protected(set) string $name = '';

    public protected(set) bool $active = true;

    public protected(set) string $categoryId = '';

    /** @var array<string, string> */
    protected array $map = [
        'name' => 'input_name',
        'active' => 'chk_active',
        'categoryId' => 'sel_category_id',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_scalar($raw = $this->input('name')) ? trim((string) $raw) : '',
            'active' => filter_var($this->input('active', false), FILTER_VALIDATE_BOOLEAN),
            'categoryId' => is_scalar($raw = $this->input('categoryId')) ? trim((string) $raw) : '',
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'active' => 'boolean',
            'categoryId' => 'required|string',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'Name',
            'active' => 'Active',
            'categoryId' => 'Category',
        ];
    }

    public function errorToastMessage(): ?string
    {
        return 'Please review the highlighted fields before saving.';
    }
}

class SelectValidationTestScreen extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    public static int $savedCount = 0;

    protected Input $input_name;

    protected Checkbox $chk_active;

    protected Select $sel_category_id;

    protected Button $btn_save;

    public static function authorize(): bool
    {
        return true;
    }

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $this->input_name = UI::input('input_name')->label('Name')->required(true);
        $this->chk_active = UI::checkbox('chk_active')->label('Active')->checked(true);
        $this->sel_category_id = UI::select('sel_category_id')
            ->label('Category')
            ->placeholder('Select Category...')
            ->required(true)
            ->options([
                ['value' => '1', 'label' => 'Audio'],
                ['value' => '2', 'label' => 'Peripherals'],
            ]);
        $this->btn_save = UI::button('btn_save')->label('Save')->action('save_detail');

        $container->add($this->input_name);
        $container->add($this->chk_active);
        $container->add($this->sel_category_id);
        $container->add($this->btn_save);
    }

    public function onSaveDetail(SaveSelectValidationTestRequest $request): void
    {
        self::$savedCount++;
        $this->toast('Saved '.$request->name.' in '.$request->categoryId, 'success');
    }
}

it('rejects missing required Select value cleanly without Checkbox/Select null TypeError and clears error once selected', function (): void {
    /** @var Tests\TestCase $this */
    SelectValidationTestScreen::$savedCount = 0;

    $screen = Screen::make(SelectValidationTestScreen::class);
    $screen->render();

    $btnId = UIIdGenerator::generateFromName(SelectValidationTestScreen::class, 'btn_save');
    $selId = UIIdGenerator::generateFromName(SelectValidationTestScreen::class, 'sel_category_id');

    // 1. Submit with empty Select (placeholder selected) -> rejected by UIRequest with error_message on Select
    $invalidResp = $this->postJson('/api/ui-event', [
        'component_id' => $btnId,
        'event' => 'click',
        'action' => 'save_detail',
        'parameters' => [
            'input_name' => 'Name 3',
            'chk_active' => true,
            'sel_category_id' => '',
        ],
    ]);

    $invalidResp->assertOk();
    expect(SelectValidationTestScreen::$savedCount)->toBe(0);
    expect($invalidResp->json("{$selId}.error_message"))->toBeString()->toContain('Category');
    expect($invalidResp->json('toast.type'))->toBe('error');
    expect($invalidResp->json('toast.message'))->toBe('Please review the highlighted fields before saving.');

    // 2. Submit with a valid Select value -> passes validation, clears error_message, executes handler
    $validResp = $this->postJson('/api/ui-event', [
        'component_id' => $btnId,
        'event' => 'click',
        'action' => 'save_detail',
        'parameters' => [
            'input_name' => 'Name 3',
            'chk_active' => true,
            'sel_category_id' => '1',
        ],
    ]);

    $validResp->assertOk();
    expect(SelectValidationTestScreen::$savedCount)->toBe(1);
    expect(array_key_exists('error_message', $validResp->json("{$selId}") ?? []))->toBeTrue();
    expect($validResp->json("{$selId}.error_message"))->toBeNull();
    expect($validResp->json('toast.type'))->toBe('success');
});
