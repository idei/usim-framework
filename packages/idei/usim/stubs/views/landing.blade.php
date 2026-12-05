@php
    $activeTopic = in_array($topic ?? 'users', ['users', 'cruds', 'platform'], true)
        ? ($topic ?? 'users')
        : 'users';
@endphp

<div class="wf">
    <style>
        .wf {
            --wf-surface: rgba(15, 23, 42, 0.55);
            --wf-code-bg: rgba(2, 6, 23, 0.78);
            --wf-border: rgba(148, 163, 184, 0.2);
            --wf-text: #e2e8f0;
            --wf-muted: #94a3b8;
            --wf-accent: #38bdf8;
            --wf-badge-bg: rgba(56, 189, 248, 0.14);
            --wf-code-text: #bae6fd;
            color: var(--wf-text);
            font-family: inherit;
        }

        .wf[data-theme="light"],
        html[data-theme="light"] .wf,
        body[data-theme="light"] .wf {
            --wf-surface: #f8fafc;
            --wf-code-bg: #0f172a;
            --wf-border: rgba(15, 23, 42, 0.12);
            --wf-text: #0f172a;
            --wf-muted: #475569;
            --wf-accent: #0284c7;
            --wf-badge-bg: rgba(2, 132, 199, 0.1);
            --wf-code-text: #e0f2fe;
        }

        .wf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
            gap: 1.25rem;
        }

        .wf-card {
            background: var(--wf-surface);
            border: 1px solid var(--wf-border);
            border-radius: 12px;
            padding: 1.35rem 1.45rem;
            display: flex;
            flex-direction: column;
            gap: 0.9rem;
        }

        .wf-card-tag {
            display: inline-block;
            align-self: flex-start;
            font-size: 0.82rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--wf-accent);
            background: var(--wf-badge-bg);
            padding: 0.28rem 0.7rem;
            border-radius: 999px;
        }

        .wf-card h3 {
            margin: 0;
            font-size: 1.24rem;
            font-weight: 600;
            line-height: 1.3;
            color: var(--wf-text);
        }

        .wf-card p {
            margin: 0;
            font-size: 1.04rem;
            line-height: 1.58;
            color: var(--wf-muted);
        }

        .wf-code {
            margin: 0;
            padding: 1.05rem 1.2rem;
            border-radius: 10px;
            background: var(--wf-code-bg);
            color: var(--wf-code-text);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.92rem;
            line-height: 1.6;
            overflow-x: auto;
            white-space: pre;
        }

        .wf-tips {
            margin: 0;
            padding-left: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 0.45rem;
            font-size: 0.98rem;
            line-height: 1.52;
            color: var(--wf-muted);
        }

        .wf-tips code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.9rem;
            color: var(--wf-accent);
        }
    </style>

    @if ($activeTopic === 'users')
        <div class="wf-grid">
            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.users.extend_tag') }}</span>
                <h3>{{ t('landing.examples.users.extend_title') }}</h3>
                <p>{{ t('landing.examples.users.extend_desc') }}</p>
                <pre class="wf-code">class User extends Authenticatable implements
    UsimUserInterface, AuthorizableActorInterface
{
    use InteractsWithUsim;

    protected $fillable = [
        'name', 'email', 'password',
        'employee_code', 'department_id',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }
}</pre>
            </article>

            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.users.existing_tag') }}</span>
                <h3>{{ t('landing.examples.users.existing_title') }}</h3>
                <p>{{ t('landing.examples.users.existing_desc') }}</p>
                <pre class="wf-code">// config/usim.php
'models' => [
    'user' => App\Models\Account::class,
],

// Or plug in a custom repository adapter (.env):
// USIM_USERS_REPOSITORY=eloquent|file|memory
// Or bind your own UserRepositoryInterface:
'repositories' => [
    'users' => App\Repositories\LegacyUserRepository::class,
],</pre>
            </article>
        </div>
    @elseif ($activeTopic === 'cruds')
        <div class="wf-grid">
            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.cruds.model_tag') }}</span>
                <h3>{{ t('landing.examples.cruds.model_title') }}</h3>
                <p>{{ t('landing.examples.cruds.model_desc') }}</p>
                <pre class="wf-code"># 1. From an existing Eloquent model (auto-inspects columns, enums &amp; relations)
php artisan usim:crud --model=Project --i18n --test --discover

# 2. Override specific widgets or scaffold a brand-new stack from scratch
php artisan usim:crud Inventory/Asset \
  --with-stack=memory \
  --fields="name:string,status:enum(AssetStatus),notes:richtext?" \
  --i18n --discover</pre>
            </article>

            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.cruds.relations_tag') }}</span>
                <h3>{{ t('landing.examples.cruds.relations_title') }}</h3>
                <p>{{ t('landing.examples.cruds.relations_desc') }}</p>
                <pre class="wf-code">// app/Models/Project.php
public function owner(): BelongsTo
{
    return $this->belongsTo(User::class, 'owner_id');
}

public function devices(): BelongsToMany
{
    return $this->belongsToMany(UsimDevice::class, 'device_project');
}

// Then run: php artisan usim:crud --model=Project --discover
// USIM scaffolds Select (owner) + ItemList (devices) + sync() automatically.</pre>
            </article>
        </div>
    @else
        <div class="wf-grid">
            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.platform.units_i18n_tag') }}</span>
                <h3>{{ t('landing.examples.platform.units_i18n_title') }}</h3>
                <p>{{ t('landing.examples.platform.units_i18n_desc') }}</p>
                <pre class="wf-code">// config/usim.php → units.structure
'sales' => [
    'parent' => 'main',
    'type' => 'department',
    'default_translations' => [
        'en' => ['display_name' => 'Sales', 'description' => 'Sales team.'],
        'es' => ['display_name' => 'Ventas', 'description' => 'Equipo comercial.'],
    ],
],

// Sync units, roles, permissions &amp; languages:
// php artisan usim:sync</pre>
                <ul class="wf-tips">
                    <li>{{ t('landing.examples.platform.tip_managers') }}</li>
                    <li>{{ t('landing.examples.platform.tip_devices') }}</li>
                </ul>
            </article>

            <article class="wf-card">
                <span class="wf-card-tag">{{ t('landing.examples.platform.rbac_tag') }}</span>
                <h3>{{ t('landing.examples.platform.rbac_title') }}</h3>
                <p>{{ t('landing.examples.platform.rbac_desc') }}</p>
                <pre class="wf-code">class ProjectManager extends Screen
{
    public static Visibility $visibility = Visibility::AUTHENTICATED;
    public static array $permissions = ['projects.access'];

    public function onDeleteProject(int $id): void
    {
        $this->requirePermission('projects.delete');
        // Or check role in active unit: $this->requireRole('admin');
        $this->service->delete($id);
    }
}</pre>
                <ul class="wf-tips">
                    <li>{{ t('landing.examples.platform.tip_permissions') }}</li>
                </ul>
            </article>
        </div>
    @endif
</div>
