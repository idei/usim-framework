/* global window, document, navigator, fetch, prompt, confirm */
(function (root) {
    'use strict';

    const BUILT_IN_HUMAN_ROLES = new Set(['root', 'admin', 'developer', 'translator', 'user', 'member', 'registered']);
    const BUILT_IN_DEVICE_ROLES = new Set(['smart_tv', 'sensor']);
    const MAPPED_PERMISSIONS = new Set([
        'home.access',
        'registered.access',
        'admin.users_manager.access',
        'admin.roles_manager.access',
        'manage.roles',
        'admin.units_manager.access',
        'units.my_units_manager.access',
        'admin.languages_manager.access',
        'admin.translate_manager.access',
        'admin.edit_translation_dialog.access',
        'create.users',
        'remove.users',
        'admin.edit_user.access',
        'admin.admin_device_pairing.access',
        'device.edit_device.access',
        'device.link.access',
        'device.kiosk_screen.access',
        'iot.telemetry',
        'device.personal.activity',
    ]);

    function clone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    function slugifyIdentifier(raw) {
        return String(raw || '')
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9_]/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function slugifyPermission(raw) {
        return String(raw || '')
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9._-]/g, '')
            .replace(/^\.+|\.+$/g, '');
    }

    function headline(str) {
        return String(str || '')
            .replace(/[._-]+/g, ' ')
            .replace(/\b\w/g, (c) => c.toUpperCase());
    }

    function standardUserRole(plan) {
        return plan.unit_mode === 'none' ? 'user' : 'member';
    }

    function buildDefaultRoles(plan) {
        const unitsEnabled = plan.unit_mode !== 'none';
        const stdRole = standardUserRole(plan);
        const rootPerms = ['admin.users_manager.access', 'admin.roles_manager.access'];
        if (unitsEnabled) rootPerms.push('admin.units_manager.access');
        if (plan.i18n_management_enabled) rootPerms.push('admin.languages_manager.access');
        rootPerms.push('manage.roles');

        const adminPerms = ['admin.users_manager.access', 'admin.edit_user.access'];
        if (plan.devices_enabled) {
            adminPerms.push('admin.admin_device_pairing.access', 'device.edit_device.access', 'device.link.access');
        }

        const roles = {
            root: {
                default_translations: { en: { display_name: 'Root' }, es: { display_name: 'Raíz' } },
                priority: 1,
                home_screen: 'Idei\\Usim\\Screens\\Admin\\UsersManager',
                permissions: rootPerms,
            },
            admin: {
                default_translations: { en: { display_name: 'Administrator' }, es: { display_name: 'Administrador' } },
                priority: 2,
                home_screen: 'Idei\\Usim\\Screens\\Admin\\UsersManager',
                permissions: adminPerms,
            },
            developer: {
                default_translations: { en: { display_name: 'Developer' }, es: { display_name: 'Programador' } },
                priority: 3,
                home_screen: 'App\\UI\\Screens\\Home',
                permissions: ['home.access', 'debug'],
            },
        };

        if (plan.i18n_management_enabled) {
            roles.translator = {
                default_translations: { en: { display_name: 'Translator' }, es: { display_name: 'Traductor' } },
                priority: 4,
                home_screen: 'Idei\\Usim\\Screens\\Admin\\TranslateManager',
                permissions: ['admin.translate_manager.access', 'admin.languages_manager.access', 'admin.edit_translation_dialog.access'],
            };
        }

        const stdPerms = ['home.access'];
        if (plan.unit_mode === 'collaborative') {
            stdPerms.push('units.my_units_manager.access');
        }
        roles[stdRole] = {
            default_translations: stdRole === 'user'
                ? { en: { display_name: 'User' }, es: { display_name: 'Usuario' } }
                : { en: { display_name: 'Member' }, es: { display_name: 'Miembro' } },
            priority: 5,
            home_screen: 'App\\UI\\Screens\\Home',
            permissions: stdPerms,
        };

        if (plan.registration_approval) {
            roles.registered = {
                default_translations: { en: { display_name: 'Registered User' }, es: { display_name: 'Usuario Registrado' } },
                priority: 5,
                home_screen: 'Idei\\Usim\\Screens\\Registered',
                permissions: ['registered.access'],
            };
        }

        if (plan.devices_enabled) {
            roles.smart_tv = {
                default_translations: { en: { display_name: 'Smart TV' }, es: { display_name: 'Smart TV' } },
                priority: 10,
                home_screen: 'Idei\\Usim\\Screens\\Device\\KioskScreen',
                permissions: ['device.kiosk_screen.access'],
                guard_name: 'device',
            };
            roles.sensor = {
                default_translations: { en: { display_name: 'Hardware Sensor' }, es: { display_name: 'Sensor de Hardware' } },
                priority: 11,
                home_screen: 'home',
                permissions: [],
                guard_name: 'device',
            };
        }

        // Preserve any custom roles defined by the user
        const existingRoles = plan.roles || {};
        Object.keys(existingRoles).forEach((name) => {
            if (!BUILT_IN_HUMAN_ROLES.has(name) && !BUILT_IN_DEVICE_ROLES.has(name) && !roles[name]) {
                roles[name] = clone(existingRoles[name]);
            }
        });

        return roles;
    }

    function applyPreset(plan, presetId) {
        const next = clone(plan || {});
        if (presetId === 'simple') {
            next.unit_mode = 'none';
            next.registration_approval = false;
            next.devices_enabled = false;
            next.device_api_keys_enabled = false;
            next.personal_devices_enabled = false;
            next.i18n_management_enabled = false;
            next.invitations_enabled = false;
            next.username_enabled = false;
            next.membership_policy = 'invitation';
        } else if (presetId === 'collaborative') {
            next.unit_mode = 'collaborative';
            next.membership_policy = 'invitation';
            next.registration_approval = false;
            next.devices_enabled = false;
            next.device_api_keys_enabled = false;
            next.personal_devices_enabled = false;
            next.i18n_management_enabled = false;
            next.invitations_enabled = true;
            next.username_enabled = true;
        } else if (presetId === 'institutional') {
            next.unit_mode = 'institutional';
            next.registration_approval = true;
            next.devices_enabled = false;
            next.device_api_keys_enabled = false;
            next.personal_devices_enabled = false;
            next.i18n_management_enabled = false;
            next.invitations_enabled = true;
            next.username_enabled = false;
        } else if (presetId === 'iot_assistive') {
            next.unit_mode = 'none';
            next.registration_approval = false;
            next.devices_enabled = true;
            next.device_api_keys_enabled = true;
            next.personal_devices_enabled = true;
            next.i18n_management_enabled = false;
            next.invitations_enabled = false;
            next.username_enabled = false;
        }
        next.roles = buildDefaultRoles(next);
        next.permissions = next.permissions || {};
        return next;
    }

    function addCustomActor(plan, rawName, isDevice) {
        const name = slugifyIdentifier(rawName);
        if (!name) return clone(plan);
        const next = clone(plan);
        next.roles = next.roles || {};
        if (next.roles[name]) return next;

        if (isDevice) {
            next.devices_enabled = true;
            next.device_api_keys_enabled = true;
            next.roles[name] = {
                default_translations: { en: { display_name: headline(name) }, es: { display_name: headline(name) } },
                priority: 12 + Object.keys(next.roles).length,
                home_screen: 'home',
                permissions: ['iot.telemetry'],
                guard_name: 'device',
            };
        } else {
            const perm = `${name}.access`;
            next.roles[name] = {
                default_translations: { en: { display_name: headline(name) }, es: { display_name: headline(name) } },
                priority: 6 + Object.keys(next.roles).length,
                home_screen: 'App\\UI\\Screens\\Home',
                permissions: ['home.access', perm],
            };
            next.permissions = next.permissions || {};
            if (!next.permissions[perm]) {
                next.permissions[perm] = {
                    default_translations: {
                        en: { display_name: headline(perm), description: `Permission: ${perm}.` },
                        es: { display_name: headline(perm), description: `Permiso: ${perm}.` },
                    },
                };
            }
        }
        return next;
    }

    function addCustomUseCase(plan, rawPermission) {
        const perm = slugifyPermission(rawPermission);
        if (!perm) return clone(plan);
        const next = clone(plan);
        next.permissions = next.permissions || {};
        if (!next.permissions[perm]) {
            next.permissions[perm] = {
                default_translations: {
                    en: { display_name: headline(perm), description: `Permission: ${perm}.` },
                    es: { display_name: headline(perm), description: `Permiso: ${perm}.` },
                },
            };
        }
        return next;
    }

    function togglePermissionLink(plan, roleName, permission) {
        if (!permission || !plan.roles || !plan.roles[roleName]) return clone(plan);
        const next = clone(plan);
        const perms = Array.isArray(next.roles[roleName].permissions) ? next.roles[roleName].permissions : [];
        const idx = perms.indexOf(permission);
        if (idx >= 0) {
            perms.splice(idx, 1);
        } else {
            perms.push(permission);
        }
        next.roles[roleName].permissions = Array.from(new Set(perms));
        return next;
    }

    function removeCustomRole(plan, roleName) {
        if (BUILT_IN_HUMAN_ROLES.has(roleName) || BUILT_IN_DEVICE_ROLES.has(roleName)) {
            return clone(plan);
        }
        const next = clone(plan);
        if (next.roles && next.roles[roleName]) {
            delete next.roles[roleName];
        }
        return next;
    }

    function buildDiagram(plan) {
        const actors = [
            { id: 'actor:guest', name: 'guest', label: 'Guest', kind: 'guest', home_screen: 'Auth/Login', is_custom: false, permissions: [] },
        ];
        const devices = [];
        const useCases = [
            { id: 'uc:auth_access', label: 'Sign in & Register', permission: null, category: 'auth', is_custom: false },
            { id: 'uc:home_workspace', label: 'Home Workspace', permission: 'home.access', category: 'core', is_custom: false },
            { id: 'uc:admin_users_roles', label: 'Manage Users & Roles', permission: 'admin.users_manager.access', category: 'admin', is_custom: false },
        ];
        const links = [
            { id: 'link:guest->auth', from: 'actor:guest', to: 'uc:auth_access', kind: 'uses', permission: null },
        ];

        if (plan.registration_approval) {
            useCases.push({ id: 'uc:waiting_approval', label: 'Waiting Approval (Registered)', permission: 'registered.access', category: 'auth', is_custom: false });
        }
        if (plan.unit_mode !== 'none') {
            useCases.push({ id: 'uc:units_management', label: 'Manage Units', permission: 'admin.units_manager.access', category: 'organization', is_custom: false });
        }
        if (plan.unit_mode === 'collaborative') {
            useCases.push({ id: 'uc:self_managed_units', label: 'My Units & Custom Roles', permission: 'units.my_units_manager.access', category: 'organization', is_custom: false });
        }
        if (plan.i18n_management_enabled) {
            useCases.push({ id: 'uc:i18n_admin', label: 'Languages & Translations', permission: 'admin.languages_manager.access', category: 'localization', is_custom: false });
        }
        if (plan.invitations_enabled) {
            useCases.push({ id: 'uc:user_invitations', label: 'Invitation Codes', permission: 'create.users', category: 'auth', is_custom: false });
        }
        if (plan.devices_enabled) {
            useCases.push({ id: 'uc:device_kiosk', label: 'Kiosk Display Mode', permission: 'device.kiosk_screen.access', category: 'hardware', is_custom: false });
            if (plan.device_api_keys_enabled) {
                useCases.push({ id: 'uc:iot_api_telemetry', label: 'Headless IoT API', permission: 'iot.telemetry', category: 'hardware', is_custom: false });
            }
            if (plan.personal_devices_enabled) {
                useCases.push({ id: 'uc:personal_device_actions', label: 'Delegated User Actions', permission: 'device.personal.activity', category: 'hardware', is_custom: false });
            }
        }

        const seenPerms = new Set(MAPPED_PERMISSIONS);
        Object.keys(plan.permissions || {}).forEach((perm) => {
            if (!seenPerms.has(perm)) {
                useCases.push({ id: `uc:${perm}`, label: headline(perm), permission: perm, category: 'custom', is_custom: true });
                seenPerms.add(perm);
            }
        });

        const ucIds = new Set(useCases.map((u) => u.id));
        const roles = plan.roles || {};
        Object.keys(roles).forEach((roleName) => {
            const meta = roles[roleName] || {};
            const guard = meta.guard_name || 'web';
            const perms = Array.isArray(meta.permissions) ? meta.permissions : [];
            const label = meta.default_translations?.en?.display_name || headline(roleName);

            if (guard === 'device') {
                if (!plan.devices_enabled) return;
                if (roleName === 'sensor' && !plan.device_api_keys_enabled) return;
                const deviceId = `device:${roleName}`;
                devices.push({
                    id: deviceId,
                    name: roleName,
                    label,
                    provisioning_mode: roleName === 'sensor' || !BUILT_IN_DEVICE_ROLES.has(roleName) ? 'api_key' : 'pairing',
                    scope: 'institutional',
                    is_custom: !BUILT_IN_DEVICE_ROLES.has(roleName),
                    permissions: perms,
                });
                if (roleName === 'smart_tv' && ucIds.has('uc:device_kiosk')) {
                    links.push({ id: `link:${deviceId}->kiosk`, from: deviceId, to: 'uc:device_kiosk', kind: 'uses', permission: 'device.kiosk_screen.access' });
                }
                if (roleName === 'sensor' && plan.device_api_keys_enabled && ucIds.has('uc:iot_api_telemetry')) {
                    links.push({ id: `link:${deviceId}->iot`, from: deviceId, to: 'uc:iot_api_telemetry', kind: 'uses', permission: 'iot.telemetry' });
                }
                perms.forEach((perm) => {
                    const target = perm === 'iot.telemetry' ? 'uc:iot_api_telemetry' : `uc:${perm}`;
                    if (perm !== 'device.kiosk_screen.access' && ucIds.has(target)) {
                        const id = `link:${deviceId}->${target}`;
                        if (!links.some((l) => l.id === id)) {
                            links.push({ id, from: deviceId, to: target, kind: 'uses', permission: perm });
                        }
                    }
                });
                return;
            }

            const actorId = `actor:${roleName}`;
            actors.push({
                id: actorId,
                name: roleName,
                label,
                kind: roleName === 'root' ? 'system' : 'human',
                home_screen: meta.home_screen || null,
                is_custom: !BUILT_IN_HUMAN_ROLES.has(roleName),
                permissions: perms,
            });
            useCases.forEach((uc) => {
                if (uc.permission && perms.includes(uc.permission)) {
                    links.push({ id: `link:${actorId}->${uc.id}`, from: actorId, to: uc.id, kind: 'uses', permission: uc.permission });
                }
            });
        });

        if (plan.devices_enabled && plan.personal_devices_enabled) {
            const personalId = 'device:personal_device';
            const stdActorId = `actor:${standardUserRole(plan)}`;
            devices.push({
                id: personalId,
                name: 'personal_device',
                label: 'Personal Device (VR / Assistive)',
                provisioning_mode: 'pairing',
                scope: 'personal',
                is_custom: false,
                permissions: ['home.access', 'device.personal.activity'],
            });
            links.push({ id: `link:${stdActorId}->${personalId}`, from: stdActorId, to: personalId, kind: 'delegates', permission: null });
            links.push({ id: `link:${personalId}->uc:personal_device_actions`, from: personalId, to: 'uc:personal_device_actions', kind: 'uses', permission: 'device.personal.activity' });
        }

        return { actors, devices, use_cases: useCases, links };
    }

    function buildCliCommand(plan) {
        const parts = [
            'php artisan usim:install',
            `--user-mode=${plan.unit_mode || 'none'}`,
            plan.registration_approval ? '--with-approval' : '--without-approval',
            plan.devices_enabled ? '--with-devices' : '--without-devices',
        ];
        if (plan.devices_enabled) {
            parts.push(plan.device_api_keys_enabled ? '--with-device-api-keys' : '--without-device-api-keys');
            parts.push(plan.personal_devices_enabled ? '--with-personal-devices' : '--without-personal-devices');
        }
        parts.push(plan.i18n_management_enabled ? '--with-i18n-management' : '--without-i18n-management');
        parts.push(plan.invitations_enabled ? '--with-invitations' : '--without-invitations');
        parts.push(plan.username_enabled ? '--with-username' : '--without-username');
        if (plan.unit_mode === 'collaborative') {
            parts.push(`--membership-policy=${plan.membership_policy || 'invitation'}`);
        }

        const customRoleSpecs = [];
        Object.keys(plan.roles || {}).forEach((name) => {
            if (!BUILT_IN_HUMAN_ROLES.has(name) && !BUILT_IN_DEVICE_ROLES.has(name)) {
                const perms = Array.isArray(plan.roles[name].permissions) ? plan.roles[name].permissions : [];
                customRoleSpecs.push(perms.length ? `${name}:${perms.join('+')}` : name);
            }
        });
        if (customRoleSpecs.length) {
            parts.push(`--roles="${customRoleSpecs.join(',')}"`);
        }

        const defaultPerms = new Set(['manage.roles', 'create.users', 'remove.users', 'debug']);
        const customPerms = Object.keys(plan.permissions || {}).filter((p) => !defaultPerms.has(p));
        if (customPerms.length) {
            parts.push(`--permissions="${customPerms.join(',')}"`);
        }

        parts.push('--no-interaction');
        return parts.join(' ');
    }

    const UsimInstallStudioModel = {
        applyPreset,
        buildDefaultRoles,
        buildDiagram,
        buildCliCommand,
        addCustomActor,
        addCustomUseCase,
        togglePermissionLink,
        removeCustomRole,
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = UsimInstallStudioModel;
    }
    if (root) {
        root.UsimInstallStudioModel = UsimInstallStudioModel;
    }

    // Browser UI controller
    if (typeof document === 'undefined' || !root || !root.__USIM_INSTALL_BOOT__) {
        return;
    }

    const boot = root.__USIM_INSTALL_BOOT__;
    const state = {
        mode: boot.mode || 'install',
        plan: null,
        presets: [],
        features: [],
        rootDefaults: { first_name: 'Root', last_name: 'User', username: 'root', email: 'root@example.com', has_password: false },
        rootUser: { first_name: 'Root', last_name: 'User', username: 'root', email: 'root@example.com', password: '' },
        diagram: { actors: [], devices: [], use_cases: [], links: [] },
        selected: null,
        connectSource: null,
        connectMode: false,
        activePreset: null,
        modalAction: 'install',
        isRunning: false,
    };

    const el = (id) => document.getElementById(id);

    function showToast(message, type = 'info') {
        const toast = el('is-toast');
        if (!toast) return;
        toast.textContent = message;
        toast.className = `usim-is-toast is-${type}`;
        toast.hidden = false;
        window.clearTimeout(showToast._timer);
        showToast._timer = window.setTimeout(() => {
            toast.hidden = true;
        }, 4200);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderPreflight(preflight) {
        const target = el('is-preflight');
        if (!target || !preflight) return;
        const badge = (ok, label) => `<span class="usim-is-badge ${ok ? 'is-ok' : 'is-warn'}">${ok ? '✓' : '!'} ${label}</span>`;
        target.innerHTML = [
            badge(preflight.env_exists, '.env'),
            badge(preflight.config_published, 'config/usim.php'),
            badge(preflight.db_connected, preflight.db_connected ? 'DB connected' : 'DB offline'),
            badge(preflight.spatie_teams, 'permission.teams=true'),
        ].join('');
    }

    function renderPresets() {
        const target = el('is-presets');
        if (!target) return;
        target.innerHTML = state.presets.map((preset) => `
            <button type="button" class="usim-is-preset ${state.activePreset === preset.id ? 'is-selected' : ''}" data-preset-id="${escapeHtml(preset.id)}">
                <strong>${escapeHtml(preset.icon)} ${escapeHtml(preset.label)}</strong>
                <span>${escapeHtml(preset.description)}</span>
            </button>
        `).join('');
        target.querySelectorAll('[data-preset-id]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.getAttribute('data-preset-id');
                state.activePreset = id;
                state.plan = applyPreset(state.plan, id);
                syncAndRender();
            });
        });
    }

    function syncControls() {
        if (!state.plan) return;
        document.querySelectorAll('[data-unit-mode]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-unit-mode') === state.plan.unit_mode);
        });
        el('is-membership-row').hidden = state.plan.unit_mode !== 'collaborative';
        el('is-membership-policy').value = state.plan.membership_policy || 'invitation';
        el('is-opt-approval').checked = Boolean(state.plan.registration_approval);
        el('is-opt-devices').checked = Boolean(state.plan.devices_enabled);
        el('is-device-subtoggles').hidden = !state.plan.devices_enabled;
        el('is-opt-device-api-keys').checked = Boolean(state.plan.device_api_keys_enabled);
        el('is-opt-personal-devices').checked = Boolean(state.plan.personal_devices_enabled);
        el('is-opt-i18n').checked = Boolean(state.plan.i18n_management_enabled);
        el('is-opt-invitations').checked = Boolean(state.plan.invitations_enabled);
        el('is-opt-username').checked = Boolean(state.plan.username_enabled);

        const hint = el('is-username-hint');
        if (state.plan.unit_mode === 'collaborative' && state.plan.membership_policy === 'invitation') {
            hint.textContent = 'Recommended ON for collaborative invitation-based teams (hides private emails).';
        } else {
            hint.textContent = 'Optional handle for peer-to-peer interactions or hiding emails.';
        }

        el('is-cli-command').textContent = buildCliCommand(state.plan);
    }

    function renderEdges() {
        const svg = el('is-diagram-edges');
        const stage = el('is-diagram-stage');
        if (!svg || !stage) return;

        const stageRect = stage.getBoundingClientRect();
        svg.setAttribute('width', String(Math.max(stage.scrollWidth, stage.clientWidth)));
        svg.setAttribute('height', String(Math.max(stage.scrollHeight, stage.clientHeight)));

        const paths = [];
        state.diagram.links.forEach((link) => {
            const fromEl = stage.querySelector(`[data-node-id="${CSS.escape(link.from)}"]`);
            const toEl = stage.querySelector(`[data-node-id="${CSS.escape(link.to)}"]`);
            if (!fromEl || !toEl) return;

            const r1 = fromEl.getBoundingClientRect();
            const r2 = toEl.getBoundingClientRect();
            const x1Center = r1.left - stageRect.left + stage.scrollLeft + r1.width / 2;
            const y1 = r1.top - stageRect.top + stage.scrollTop + r1.height / 2;
            const x2Center = r2.left - stageRect.left + stage.scrollLeft + r2.width / 2;
            const y2 = r2.top - stageRect.top + stage.scrollTop + r2.height / 2;

            const goingRight = x2Center >= x1Center;
            const x1 = goingRight ? r1.right - stageRect.left + stage.scrollLeft : r1.left - stageRect.left + stage.scrollLeft;
            const x2 = goingRight ? r2.left - stageRect.left + stage.scrollLeft : r2.right - stageRect.left + stage.scrollLeft;
            const dx = Math.max(36, Math.abs(x2 - x1) * 0.45);
            const c1x = goingRight ? x1 + dx : x1 - dx;
            const c2x = goingRight ? x2 - dx : x2 + dx;

            const isDelegation = link.kind === 'delegates';
            const color = isDelegation ? '#a78bfa' : 'rgba(56, 189, 248, 0.55)';
            const dash = isDelegation ? 'stroke-dasharray="5 4"' : '';
            const highlighted = state.selected && (state.selected.id === link.from || state.selected.id === link.to);
            paths.push(`<path d="M ${x1} ${y1} C ${c1x} ${y1}, ${c2x} ${y2}, ${x2} ${y2}" fill="none" stroke="${highlighted ? '#38bdf8' : color}" stroke-width="${highlighted ? 2.4 : 1.5}" ${dash} />`);
        });
        svg.innerHTML = paths.join('');
    }

    function renderDiagram() {
        state.diagram = buildDiagram(state.plan);

        const actorsEl = el('is-lane-actors');
        const useCasesEl = el('is-lane-usecases');
        const devicesEl = el('is-lane-devices');

        actorsEl.innerHTML = state.diagram.actors.map((a) => `
            <div class="usim-is-node ${state.selected?.id === a.id ? 'is-selected' : ''}" data-node-kind="actor" data-node-id="${escapeHtml(a.id)}" data-role-name="${escapeHtml(a.name)}">
                <div class="usim-is-node-title">${a.kind === 'system' ? '🛡️' : a.kind === 'guest' ? '👤' : '🧑'} ${escapeHtml(a.label)}</div>
                <div class="usim-is-node-sub">${escapeHtml(a.name)}${a.is_custom ? ' · custom' : ''} · ${a.permissions.length} perms</div>
            </div>
        `).join('');

        useCasesEl.innerHTML = state.diagram.use_cases.map((uc) => `
            <div class="usim-is-node is-usecase ${state.selected?.id === uc.id ? 'is-selected' : ''}" data-node-kind="usecase" data-node-id="${escapeHtml(uc.id)}" data-permission="${escapeHtml(uc.permission || '')}">
                <div class="usim-is-node-title">${escapeHtml(uc.label)}</div>
                <div class="usim-is-node-sub">${uc.permission ? escapeHtml(uc.permission) : 'public'}</div>
            </div>
        `).join('');

        devicesEl.innerHTML = state.diagram.devices.length
            ? state.diagram.devices.map((d) => {
                const cls = d.scope === 'personal' ? 'is-device-personal' : (d.provisioning_mode === 'api_key' ? 'is-device-apikey' : '');
                const icon = d.scope === 'personal' ? '🥽' : (d.provisioning_mode === 'api_key' ? '📡' : '📺');
                const tag = d.scope === 'personal' ? 'personal · delegated' : (d.provisioning_mode === 'api_key' ? 'API key · headless' : 'PIN pairing');
                return `
                    <div class="usim-is-node ${cls} ${state.selected?.id === d.id ? 'is-selected' : ''}" data-node-kind="device" data-node-id="${escapeHtml(d.id)}" data-role-name="${escapeHtml(d.name)}">
                        <div class="usim-is-node-title">${icon} ${escapeHtml(d.label)}</div>
                        <div class="usim-is-node-sub">${escapeHtml(tag)}</div>
                    </div>
                `;
            }).join('')
            : '<p class="usim-is-hint">Devices disabled. Toggle <strong>Devices / IoT Module</strong> to add Kiosk, Sensors, or Personal Devices.</p>';

        document.querySelectorAll('#is-diagram-stage [data-node-id]').forEach((node) => {
            node.addEventListener('click', () => {
                const kind = node.getAttribute('data-node-kind');
                const id = node.getAttribute('data-node-id');
                const roleName = node.getAttribute('data-role-name');
                const perm = node.getAttribute('data-permission');

                if (state.connectMode) {
                    if ((kind === 'actor' || kind === 'device') && roleName && roleName !== 'guest' && roleName !== 'personal_device') {
                        state.connectSource = roleName;
                        el('is-connect-status').textContent = `Linking ${roleName} → pick a use case…`;
                        el('is-connect-status').hidden = false;
                        return;
                    }
                    if (kind === 'usecase' && state.connectSource && perm) {
                        state.plan = togglePermissionLink(state.plan, state.connectSource, perm);
                        showToast(`Updated ${state.connectSource} ↔ ${perm}`, 'success');
                        state.connectSource = null;
                        el('is-connect-status').textContent = 'Select an actor or device…';
                        syncAndRender();
                        return;
                    }
                }

                state.selected = { kind, id, roleName, permission: perm };
                renderDiagram();
                renderInspector();
            });
        });

        window.requestAnimationFrame(renderEdges);
    }

    function renderInspector() {
        const target = el('is-inspector');
        if (!target || !state.selected) {
            if (target) target.innerHTML = '<p class="usim-is-hint">Click any Actor, Use Case, or Device in the diagram to inspect or edit its permissions.</p>';
            return;
        }

        if (state.selected.kind === 'actor' || state.selected.kind === 'device') {
            const roleName = state.selected.roleName;
            if (roleName === 'guest') {
                target.innerHTML = '<strong>👤 Guest</strong><p class="usim-is-hint">Unauthenticated visitor. Accesses Sign in &amp; Register flows.</p>';
                return;
            }
            if (roleName === 'personal_device') {
                target.innerHTML = `
                    <strong>🥽 Personal Device (VR / Assistive)</strong>
                    <p class="usim-is-hint">Acts on behalf of its human owner using strictly scoped delegated permissions. Forbidden scopes (<code>admin.*</code>, <code>manage.roles</code>, <code>auth.change_email</code>, <code>auth.change_password</code>) are always blocked — even for <code>root</code>.</p>
                `;
                return;
            }
            const meta = state.plan.roles?.[roleName];
            if (!meta) {
                target.innerHTML = '<p class="usim-is-hint">Select another element.</p>';
                return;
            }
            const assigned = new Set(Array.isArray(meta.permissions) ? meta.permissions : []);
            const assignable = state.diagram.use_cases.filter((u) => u.permission);
            const canDelete = !BUILT_IN_HUMAN_ROLES.has(roleName) && !BUILT_IN_DEVICE_ROLES.has(roleName);

            target.innerHTML = `
                <div><strong>${escapeHtml(meta.default_translations?.en?.display_name || roleName)}</strong> <code>${escapeHtml(roleName)}</code></div>
                <div class="usim-is-section-title">Assigned Permissions</div>
                <div class="usim-is-check-list">
                    ${assignable.map((uc) => `
                        <label class="usim-is-check-item">
                            <input type="checkbox" data-toggle-perm="${escapeHtml(uc.permission)}" ${assigned.has(uc.permission) ? 'checked' : ''}>
                            <span>${escapeHtml(uc.label)} <small>(${escapeHtml(uc.permission)})</small></span>
                        </label>
                    `).join('')}
                </div>
                ${canDelete ? `<button type="button" id="is-delete-role" class="usim-is-btn is-danger">🗑 Delete custom role</button>` : ''}
            `;
            target.querySelectorAll('[data-toggle-perm]').forEach((chk) => {
                chk.addEventListener('change', () => {
                    state.plan = togglePermissionLink(state.plan, roleName, chk.getAttribute('data-toggle-perm'));
                    syncAndRender();
                });
            });
            const delBtn = el('is-delete-role');
            if (delBtn) {
                delBtn.addEventListener('click', () => {
                    state.plan = removeCustomRole(state.plan, roleName);
                    state.selected = null;
                    syncAndRender();
                });
            }
            return;
        }

        if (state.selected.kind === 'usecase') {
            const perm = state.selected.permission;
            if (!perm) {
                target.innerHTML = '<strong>Public Use Case</strong><p class="usim-is-hint">Accessible to unauthenticated guests.</p>';
                return;
            }
            const roleNames = Object.keys(state.plan.roles || {});
            target.innerHTML = `
                <div><strong>Use Case:</strong> <code>${escapeHtml(perm)}</code></div>
                <div class="usim-is-section-title">Granted To</div>
                <div class="usim-is-check-list">
                    ${roleNames.map((name) => {
                        const checked = (state.plan.roles[name].permissions || []).includes(perm);
                        return `<label class="usim-is-check-item"><input type="checkbox" data-toggle-role="${escapeHtml(name)}" ${checked ? 'checked' : ''}><span>${escapeHtml(name)}</span></label>`;
                    }).join('')}
                </div>
            `;
            target.querySelectorAll('[data-toggle-role]').forEach((chk) => {
                chk.addEventListener('change', () => {
                    state.plan = togglePermissionLink(state.plan, chk.getAttribute('data-toggle-role'), perm);
                    syncAndRender();
                });
            });
        }
    }

    function renderEnvPreview(envMap) {
        const target = el('is-env-preview');
        if (!target || !envMap) return;
        target.textContent = Object.entries(envMap).map(([k, v]) => `${k}=${v}`).join('\n');
    }

    let previewTimer = null;
    function syncAndRender() {
        syncControls();
        renderPresets();
        renderDiagram();
        renderInspector();

        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(async () => {
            try {
                const resp = await fetch(`${boot.apiBase}/preview`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': boot.csrfToken,
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({ plan: state.plan }),
                });
                if (!resp.ok) return;
                const data = await resp.json();
                renderEnvPreview(data.env_preview);
                if (data.cli_command) el('is-cli-command').textContent = data.cli_command;
            } catch (_) {
                // Keep client preview reactive even if offline
            }
        }, 120);
    }

    async function loadInitialState() {
        const resp = await fetch(`${boot.apiBase}/state?mode=${encodeURIComponent(state.mode)}`, {
            headers: { Accept: 'application/json' },
        });
        if (!resp.ok) {
            showToast('Failed to load installer state.', 'error');
            return;
        }
        const data = await resp.json();
        state.mode = data.mode;
        state.presets = data.presets || [];
        state.features = data.features || [];
        state.plan = data.plan;
        if (data.root_user) {
            state.rootDefaults = { ...state.rootDefaults, ...data.root_user };
            state.rootUser = {
                first_name: state.rootDefaults.first_name || 'Root',
                last_name: state.rootDefaults.last_name || 'User',
                username: state.rootDefaults.username || 'root',
                email: state.rootDefaults.email || 'root@example.com',
                password: '',
            };
        }
        syncModeUI();
        syncRootInputs();
        renderPreflight(data.preflight);
        renderEnvPreview(data.env_preview);

        const extraBox = el('is-extra-features');
        const builtIns = new Set(['units', 'registration_approval', 'devices', 'i18n_management', 'invitations', 'username']);
        const extras = state.features.filter((f) => !builtIns.has(f.id));
        extraBox.innerHTML = extras.map((f) => `
            <label class="usim-is-toggle">
                <input type="checkbox" data-extra-feature="${escapeHtml(f.id)}" ${state.plan.extra_features?.[f.id] ? 'checked' : ''}>
                <span><strong>${escapeHtml(f.label)}</strong><small>${escapeHtml(f.description || '')}</small></span>
            </label>
        `).join('');
        extraBox.querySelectorAll('[data-extra-feature]').forEach((chk) => {
            chk.addEventListener('change', () => {
                state.plan.extra_features = state.plan.extra_features || {};
                state.plan.extra_features[chk.getAttribute('data-extra-feature')] = chk.checked;
                syncAndRender();
            });
        });

        syncAndRender();
    }

    function syncModeUI() {
        const pill = el('is-mode-pill');
        const applyBtn = el('is-apply-btn');
        const fullInstallBtn = el('is-run-install-btn');
        if (pill) {
            pill.textContent = state.mode === 'day2' ? 'Day-2 Config' : 'Day-0 Setup';
            pill.className = `usim-is-pill ${state.mode === 'day2' ? 'is-day2' : 'is-install'}`;
        }
        if (applyBtn) {
            applyBtn.textContent = state.mode === 'day2' ? '🚀 Apply & Sync' : '🚀 Run Install';
        }
        if (fullInstallBtn) {
            fullInstallBtn.hidden = state.mode !== 'day2';
        }
    }

    function passwordPlaceholder() {
        return state.rootDefaults.has_password
            ? 'Leave blank to keep current password'
            : 'Leave blank to auto-generate random password';
    }

    function syncRootInputs() {
        const ph = passwordPlaceholder();
        const pairs = [
            ['is-root-first-name', 'is-modal-root-first', 'first_name'],
            ['is-root-last-name', 'is-modal-root-last', 'last_name'],
            ['is-root-username', 'is-modal-root-username', 'username'],
            ['is-root-email', 'is-modal-root-email', 'email'],
            ['is-root-password', 'is-modal-root-password', 'password'],
        ];
        pairs.forEach(([sideId, modalId, key]) => {
            const sideEl = el(sideId);
            const modalEl = el(modalId);
            if (sideEl && sideEl.value !== state.rootUser[key]) sideEl.value = state.rootUser[key] || '';
            if (modalEl && modalEl.value !== state.rootUser[key]) modalEl.value = state.rootUser[key] || '';
        });

        const sidePwd = el('is-root-password');
        const modalPwd = el('is-modal-root-password');
        if (sidePwd) sidePwd.placeholder = ph;
        if (modalPwd) modalPwd.placeholder = ph;

        const hint = state.rootDefaults.has_password
            ? 'A root password is already configured in .env. Leave password blank to keep it.'
            : 'Leave fields untouched to use defaults (a secure 16-character password will be auto-generated if left blank).';
        if (el('is-root-hint')) el('is-root-hint').textContent = hint;
        if (el('is-modal-password-hint')) el('is-modal-password-hint').textContent = hint;
    }

    function togglePasswordVisibility(inputId, btnId) {
        const input = el(inputId);
        const btn = el(btnId);
        if (!input || !btn) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        btn.textContent = isPassword ? '🙈' : '👁';
    }

    function renderExecutionOutput(text, ok) {
        const details = el('is-output-details');
        const log = el('is-output-log');
        const badge = el('is-output-badge');
        if (log) {
            log.textContent = text || '(no output)';
            log.scrollTop = log.scrollHeight;
        }
        if (badge) {
            badge.hidden = false;
            badge.textContent = ok ? '✓ OK' : '✗ Failed';
            badge.className = `usim-is-badge ${ok ? 'is-ok' : 'is-warn'}`;
        }
        if (details) {
            details.open = true;
        }
    }

    function validateRootUserInput() {
        const email = (state.rootUser.email || '').trim();
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            return 'Please provide a valid root email address (or leave it empty for default).';
        }
        const username = (state.rootUser.username || '').trim().replace(/^@+/, '');
        if (username && !/^[a-z0-9][a-z0-9_]{1,29}$/i.test(username)) {
            return 'Root username must be 2–30 characters (letters, numbers, underscores).';
        }
        const password = (state.rootUser.password || '').trim();
        if (password) {
            if (password.toUpperCase() === 'CHANGE_ME') {
                return 'Root password cannot be CHANGE_ME.';
            }
            if (password.length < 8) {
                return 'Root password must be at least 8 characters (or leave blank for default/auto-generate).';
            }
        }
        return null;
    }

    function updateModalCliPreview() {
        const cliEl = el('is-modal-cli');
        if (!cliEl || !state.plan) return;
        let cmd = buildCliCommand(state.plan);
        if (state.modalAction === 'install' && el('is-modal-force')?.checked) {
            cmd = cmd.replace('--no-interaction', '--force --no-interaction');
        }
        cliEl.textContent = cmd;
    }

    function openExecutionModal(action) {
        state.modalAction = action;
        syncRootInputs();

        const isInstall = action === 'install';
        el('is-modal-title').textContent = isInstall ? '🚀 Run USIM Installation' : '🚀 Apply & Sync Configuration';
        el('is-modal-subtitle').textContent = isInstall
            ? 'Review or customize the root user below, or leave the default values as-is. Live command output will also stream in your terminal.'
            : 'Apply this configuration to .env & config/usim.php and synchronize roles/units. You may also leave root user fields unchanged.';
        el('is-modal-force-row').hidden = !isInstall;
        el('is-modal-cli-wrap').hidden = !isInstall;
        el('is-modal-error').hidden = true;
        el('is-modal-console-wrap').hidden = true;
        el('is-modal-console').textContent = '';
        el('is-modal-confirm').disabled = false;
        el('is-modal-confirm').textContent = isInstall ? '🚀 Run Install' : '🚀 Apply & Sync';
        el('is-modal-cancel').textContent = 'Cancel';
        updateModalCliPreview();
        el('is-exec-modal').hidden = false;
    }

    function closeExecutionModal() {
        if (state.isRunning) return;
        el('is-exec-modal').hidden = true;
    }

    async function executeApply(action, force) {
        const validationError = validateRootUserInput();
        const errBox = el('is-modal-error');
        if (validationError) {
            errBox.textContent = validationError;
            errBox.hidden = false;
            return;
        }
        errBox.hidden = true;

        const confirmBtn = el('is-modal-confirm');
        const cancelBtn = el('is-modal-cancel');
        const closeBtn = el('is-modal-close');
        const consoleWrap = el('is-modal-console-wrap');
        const consoleEl = el('is-modal-console');
        const statusEl = el('is-modal-console-status');

        state.isRunning = true;
        confirmBtn.disabled = true;
        cancelBtn.disabled = true;
        closeBtn.disabled = true;
        consoleWrap.hidden = false;
        statusEl.textContent = action === 'install'
            ? '⏳ Running php artisan usim:install… (live progress is streaming in your terminal)'
            : '⏳ Applying configuration & syncing…';
        consoleEl.textContent = action === 'install'
            ? 'Executing php artisan usim:install in CLI subprocess…\nCheck your terminal for live step-by-step progress.'
            : 'Saving .env & config/usim.php and synchronizing roles/units…';

        try {
            const resp = await fetch(`${boot.apiBase}/apply`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': boot.csrfToken,
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    action,
                    force: Boolean(force),
                    plan: state.plan,
                    root_user: {
                        first_name: (state.rootUser.first_name || '').trim(),
                        last_name: (state.rootUser.last_name || '').trim(),
                        username: (state.rootUser.username || '').trim(),
                        email: (state.rootUser.email || '').trim(),
                        password: (state.rootUser.password || '').trim(),
                    },
                }),
            });

            const rawText = await resp.text();
            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (_) {
                data = {
                    applied: false,
                    message: `Server returned HTTP ${resp.status} (non-JSON response).`,
                    output: rawText.slice(0, 4000),
                };
            }

            const outputText = data.output || data.message || '';
            consoleEl.textContent = outputText || '(no output)';
            consoleEl.scrollTop = consoleEl.scrollHeight;
            renderExecutionOutput(outputText, Boolean(resp.ok && data.applied));

            if (!resp.ok || !data.applied) {
                statusEl.textContent = `✗ Failed (exit code ${data.exit_code ?? resp.status})`;
                errBox.textContent = data.message || 'Execution failed.';
                errBox.hidden = false;
                showToast(data.message || 'Apply failed.', 'error');
                return;
            }

            statusEl.textContent = action === 'install'
                ? '✓ Installation completed successfully (exit code 0)'
                : '✓ Configuration saved & synchronized';

            if (data.plan) state.plan = data.plan;
            if (data.preflight) {
                renderPreflight(data.preflight);
                if (data.preflight.installed) {
                    state.mode = 'day2';
                    syncModeUI();
                }
            }
            if (data.root_user) {
                state.rootDefaults = { ...state.rootDefaults, ...data.root_user };
                state.rootUser = {
                    first_name: state.rootDefaults.first_name || 'Root',
                    last_name: state.rootDefaults.last_name || 'User',
                    username: state.rootDefaults.username || 'root',
                    email: state.rootDefaults.email || 'root@example.com',
                    password: '',
                };
                syncRootInputs();
            }
            renderEnvPreview(data.env_preview);
            syncAndRender();
            cancelBtn.textContent = 'Close';
            showToast(data.message || 'Saved successfully!', 'success');
        } catch (err) {
            const msg = `Request failed: ${err?.message || String(err)}`;
            statusEl.textContent = '✗ Network / execution error';
            consoleEl.textContent = msg;
            errBox.textContent = msg;
            errBox.hidden = false;
            renderExecutionOutput(msg, false);
            showToast(msg, 'error');
        } finally {
            state.isRunning = false;
            confirmBtn.disabled = false;
            cancelBtn.disabled = false;
            closeBtn.disabled = false;
        }
    }

    function wireControls() {
        el('is-theme-toggle').addEventListener('click', () => {
            const html = document.documentElement;
            const next = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', next);
            el('is-theme-toggle').textContent = next === 'light' ? '☀️' : '🌙';
        });

        el('is-copy-cli').addEventListener('click', async () => {
            const cmd = buildCliCommand(state.plan);
            try {
                await navigator.clipboard.writeText(cmd);
                showToast('CLI command copied to clipboard.', 'success');
            } catch (_) {
                showToast(cmd, 'info');
            }
        });

        el('is-apply-btn').addEventListener('click', () => {
            const action = state.mode === 'day2' ? 'sync' : 'install';
            openExecutionModal(action);
        });

        el('is-run-install-btn')?.addEventListener('click', () => {
            openExecutionModal('install');
        });

        el('is-modal-close')?.addEventListener('click', closeExecutionModal);
        el('is-modal-cancel')?.addEventListener('click', closeExecutionModal);
        el('is-exec-modal')?.addEventListener('click', (e) => {
            if (e.target === el('is-exec-modal')) closeExecutionModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !el('is-exec-modal')?.hidden) {
                closeExecutionModal();
            }
        });

        el('is-modal-force')?.addEventListener('change', updateModalCliPreview);
        el('is-modal-reset-root')?.addEventListener('click', () => {
            state.rootUser = {
                first_name: state.rootDefaults.first_name || 'Root',
                last_name: state.rootDefaults.last_name || 'User',
                username: state.rootDefaults.username || 'root',
                email: state.rootDefaults.email || 'root@example.com',
                password: '',
            };
            syncRootInputs();
        });

        el('is-modal-confirm')?.addEventListener('click', () => {
            executeApply(state.modalAction, Boolean(el('is-modal-force')?.checked));
        });

        const rootBindings = [
            ['is-root-first-name', 'is-modal-root-first', 'first_name'],
            ['is-root-last-name', 'is-modal-root-last', 'last_name'],
            ['is-root-username', 'is-modal-root-username', 'username'],
            ['is-root-email', 'is-modal-root-email', 'email'],
            ['is-root-password', 'is-modal-root-password', 'password'],
        ];
        rootBindings.forEach(([sideId, modalId, key]) => {
            const bind = (srcId, peerId) => {
                el(srcId)?.addEventListener('input', (e) => {
                    state.rootUser[key] = e.target.value;
                    const peer = el(peerId);
                    if (peer && peer.value !== e.target.value) peer.value = e.target.value;
                });
            };
            bind(sideId, modalId);
            bind(modalId, sideId);
        });

        el('is-root-password-toggle')?.addEventListener('click', () => togglePasswordVisibility('is-root-password', 'is-root-password-toggle'));
        el('is-modal-password-toggle')?.addEventListener('click', () => togglePasswordVisibility('is-modal-root-password', 'is-modal-password-toggle'));

        document.querySelectorAll('[data-unit-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.activePreset = null;
                state.plan.unit_mode = btn.getAttribute('data-unit-mode');
                state.plan.roles = buildDefaultRoles(state.plan);
                syncAndRender();
            });
        });

        el('is-membership-policy').addEventListener('change', (e) => {
            state.activePreset = null;
            state.plan.membership_policy = e.target.value;
            if (state.plan.unit_mode === 'collaborative' && e.target.value === 'invitation') {
                state.plan.username_enabled = true;
            }
            syncAndRender();
        });

        const toggleBind = (id, key, rebuildRoles = false) => {
            el(id).addEventListener('change', (e) => {
                state.activePreset = null;
                state.plan[key] = e.target.checked;
                if (key === 'devices_enabled' && e.target.checked) {
                    state.plan.device_api_keys_enabled = true;
                    state.plan.personal_devices_enabled = true;
                }
                if (rebuildRoles) state.plan.roles = buildDefaultRoles(state.plan);
                syncAndRender();
            });
        };

        toggleBind('is-opt-approval', 'registration_approval', true);
        toggleBind('is-opt-devices', 'devices_enabled', true);
        toggleBind('is-opt-device-api-keys', 'device_api_keys_enabled', false);
        toggleBind('is-opt-personal-devices', 'personal_devices_enabled', false);
        toggleBind('is-opt-i18n', 'i18n_management_enabled', true);
        toggleBind('is-opt-invitations', 'invitations_enabled', false);
        toggleBind('is-opt-username', 'username_enabled', false);

        el('is-add-actor').addEventListener('click', () => {
            const name = prompt('New human actor / role name (e.g. editor, reviewer):');
            if (!name) return;
            state.plan = addCustomActor(state.plan, name, false);
            syncAndRender();
        });

        el('is-add-device').addEventListener('click', () => {
            const name = prompt('New IoT device role name (e.g. plc_node, badge_reader):');
            if (!name) return;
            state.plan = addCustomActor(state.plan, name, true);
            syncAndRender();
        });

        el('is-add-personal-hint').addEventListener('click', () => {
            state.plan.devices_enabled = true;
            state.plan.personal_devices_enabled = true;
            state.plan.roles = buildDefaultRoles(state.plan);
            state.selected = { kind: 'device', id: 'device:personal_device', roleName: 'personal_device' };
            syncAndRender();
            showToast('Personal Devices enabled (VR / assistive scoped delegation).', 'success');
        });

        el('is-add-usecase').addEventListener('click', () => {
            const perm = prompt('New use case permission (e.g. reports.export, billing.manage):');
            if (!perm) return;
            state.plan = addCustomUseCase(state.plan, perm);
            syncAndRender();
        });

        el('is-connect-toggle').addEventListener('click', () => {
            state.connectMode = !state.connectMode;
            state.connectSource = null;
            el('is-connect-toggle').classList.toggle('is-active', state.connectMode);
            el('is-connect-status').hidden = !state.connectMode;
            el('is-connect-status').textContent = 'Select an actor or device…';
        });

        window.addEventListener('resize', () => window.requestAnimationFrame(renderEdges));
    }

    wireControls();
    loadInitialState();
})(typeof globalThis !== 'undefined' ? globalThis : this);
