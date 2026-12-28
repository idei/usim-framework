<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

/**
 * Immutable descriptor for an installable/toggleable USIM capability.
 *
 * Built-in features and future application/plugin features registered via
 * `config('usim.install.features')` share this uniform contract so CLI prompts,
 * flags, and future web installers operate on the same metadata.
 */
final readonly class InstallFeatureDescriptor
{
    /**
     * @param  list<string>  $envKeys
     * @param  list<string>  $configKeys
     * @param  list<string>  $roles
     * @param  list<string>  $adminPermissions
     * @param  list<string>  $requires
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $category = 'extensibility',
        public bool $defaultEnabled = false,
        public array $envKeys = [],
        public array $configKeys = [],
        public array $roles = [],
        public array $adminPermissions = [],
        public array $requires = [],
        public array $meta = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(string $id, array $data): self
    {
        $cleanId = strtolower(trim($id));
        $label = is_string($data['label'] ?? null) && trim($data['label']) !== ''
            ? trim($data['label'])
            : ucfirst(str_replace(['_', '-'], ' ', $cleanId));
        $description = is_string($data['description'] ?? null) ? trim($data['description']) : '';
        $category = is_string($data['category'] ?? null) && trim($data['category']) !== ''
            ? strtolower(trim($data['category']))
            : 'extensibility';

        $envKeys = self::normalizeStringList($data['env_keys'] ?? null);
        if ($envKeys === [] && is_string($data['env_key'] ?? null) && trim($data['env_key']) !== '') {
            $envKeys = [trim($data['env_key'])];
        }

        $configKeys = self::normalizeStringList($data['config_keys'] ?? null);
        if ($configKeys === [] && is_string($data['config_key'] ?? null) && trim($data['config_key']) !== '') {
            $configKeys = [trim($data['config_key'])];
        }

        /** @var array<string, mixed> $meta */
        $meta = [];
        if (is_array($data['meta'] ?? null)) {
            foreach ($data['meta'] as $k => $v) {
                if (is_string($k)) {
                    $meta[$k] = $v;
                }
            }
        }

        return new self(
            id: $cleanId,
            label: $label,
            description: $description,
            category: $category,
            defaultEnabled: (bool) ($data['default_enabled'] ?? false),
            envKeys: $envKeys,
            configKeys: $configKeys,
            roles: self::normalizeStringList($data['roles'] ?? null),
            adminPermissions: self::normalizeStringList($data['admin_permissions'] ?? null),
            requires: self::normalizeStringList($data['requires'] ?? null),
            meta: $meta,
        );
    }

    /**
     * @return array{
     *     id: string,
     *     label: string,
     *     description: string,
     *     category: string,
     *     default_enabled: bool,
     *     env_keys: list<string>,
     *     config_keys: list<string>,
     *     roles: list<string>,
     *     admin_permissions: list<string>,
     *     requires: list<string>,
     *     meta: array<string, mixed>
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'description' => $this->description,
            'category' => $this->category,
            'default_enabled' => $this->defaultEnabled,
            'env_keys' => $this->envKeys,
            'config_keys' => $this->configKeys,
            'roles' => $this->roles,
            'admin_permissions' => $this->adminPermissions,
            'requires' => $this->requires,
            'meta' => $this->meta,
        ];
    }

    /**
     * @return list<string>
     */
    private static function normalizeStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $result[] = trim($item);
            }
        }

        return array_values(array_unique($result));
    }
}
