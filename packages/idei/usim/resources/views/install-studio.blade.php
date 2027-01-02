<!DOCTYPE html>
<html lang="en" data-theme="dark" class="usim-is-html">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ $csrfToken }}">
    <title>USIM Installer &amp; Access Modeler</title>
    <link rel="stylesheet" href="{{ $assetBase }}/ui-theme-tokens.css">
    <link rel="stylesheet" href="{{ $assetBase }}/install-studio.css">
</head>

<body class="usim-is-body">
    <div id="install-studio-app" class="usim-is-shell">
        <header class="usim-is-topbar">
            <div class="usim-is-topbar-group">
                <span class="usim-is-brand">🧩 USIM Setup &amp; Access Modeler</span>
                <span id="is-mode-pill" class="usim-is-pill {{ $mode === 'day2' ? 'is-day2' : 'is-install' }}">
                    {{ $mode === 'day2' ? 'Day-2 Config' : 'Day-0 Setup' }}
                </span>
                <a href="/design" id="is-map-link" class="usim-is-btn is-ghost" title="Back to Architecture Map" {{ $mode === 'day2' ? '' : 'hidden' }}>🗺 Architecture Map</a>
            </div>

            <div class="usim-is-topbar-group">
                <button type="button" id="is-theme-toggle" class="usim-is-btn is-ghost" title="Toggle Dark/Light theme">🌙</button>
                <button type="button" id="is-copy-cli" class="usim-is-btn" title="Copy equivalent php artisan usim:install command">📋 Copy CLI</button>
                <button type="button" id="is-run-install-btn" class="usim-is-btn" title="Run full php artisan usim:install command" {{ $mode === 'day2' ? '' : 'hidden' }}>⚙ Run Full Install</button>
                <button type="button" id="is-apply-btn" class="usim-is-btn is-primary">
                    {{ $mode === 'day2' ? '🚀 Apply & Sync' : '🚀 Run Install' }}
                </button>
            </div>
        </header>

        <div class="usim-is-workspace">
            <aside class="usim-is-left">
                <section class="usim-is-section">
                    <div class="usim-is-section-title">Environment Preflight</div>
                    <div id="is-preflight" class="usim-is-preflight">Checking…</div>
                </section>

                <section class="usim-is-section">
                    <div class="usim-is-section-title">Archetype Presets</div>
                    <div id="is-presets" class="usim-is-presets"></div>
                </section>

                <section class="usim-is-section">
                    <div class="usim-is-section-title">Groups / Organizational Units</div>
                    <div class="usim-is-segmented" id="is-unit-mode" role="group" aria-label="Unit mode">
                        <button type="button" class="usim-is-seg-btn" data-unit-mode="none" title="Implicit single-unit `main` (Spatie teams=true)">No Groups</button>
                        <button type="button" class="usim-is-seg-btn" data-unit-mode="institutional">Institutional</button>
                        <button type="button" class="usim-is-seg-btn" data-unit-mode="collaborative">Collaborative</button>
                    </div>
                    <p class="usim-is-hint">Spatie <code>permission.teams</code> stays <code>true</code> on system unit <code>main</code> in all modes.</p>

                    <div id="is-membership-row" class="usim-is-field-row" hidden>
                        <label for="is-membership-policy" class="usim-is-label">Collaborative join policy</label>
                        <select id="is-membership-policy" class="usim-is-select">
                            <option value="invitation">By invitation (accept/decline)</option>
                            <option value="direct">Direct addition by unit admin</option>
                        </select>
                    </div>
                </section>

                <section class="usim-is-section">
                    <div class="usim-is-section-title">Capabilities</div>
                    <div class="usim-is-toggles">
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-opt-approval">
                            <span>
                                <strong>Registration Approval</strong>
                                <small>Enables vendor-first <code>Registered</code> waiting screen</small>
                            </span>
                        </label>
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-opt-devices">
                            <span>
                                <strong>Devices / IoT Module</strong>
                                <small>Pairing, Kiosk mode, and device roles</small>
                            </span>
                        </label>
                        <div id="is-device-subtoggles" class="usim-is-subtoggles" hidden>
                            <label class="usim-is-toggle is-nested">
                                <input type="checkbox" id="is-opt-device-api-keys">
                                <span>
                                    <strong>IoT API Keys</strong>
                                    <small>SHA-256 keys for headless sensors</small>
                                </span>
                            </label>
                            <label class="usim-is-toggle is-nested">
                                <input type="checkbox" id="is-opt-personal-devices">
                                <span>
                                    <strong>Personal Devices</strong>
                                    <small>VR, accessibility &amp; elder-care scoped devices</small>
                                </span>
                            </label>
                        </div>
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-opt-i18n">
                            <span>
                                <strong>Language Administration</strong>
                                <small>Runtime EN/ES selector stays enabled either way</small>
                            </span>
                        </label>
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-opt-invitations">
                            <span>
                                <strong>Invitation Codes</strong>
                                <small>Single-use onboarding links from UsersManager</small>
                            </span>
                        </label>
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-opt-username">
                            <span>
                                <strong>@username Identity</strong>
                                <small id="is-username-hint">Optional handle to hide email in invitations/social flows</small>
                            </span>
                        </label>
                    </div>
                    <div id="is-extra-features" class="usim-is-toggles"></div>
                </section>

                <section class="usim-is-section">
                    <div class="usim-is-section-title">Root User Credentials</div>
                    <div class="usim-is-form-grid">
                        <div class="usim-is-field-row">
                            <label for="is-root-first-name" class="usim-is-label">First Name</label>
                            <input type="text" id="is-root-first-name" class="usim-is-input" placeholder="Root" autocomplete="off">
                        </div>
                        <div class="usim-is-field-row">
                            <label for="is-root-last-name" class="usim-is-label">Last Name</label>
                            <input type="text" id="is-root-last-name" class="usim-is-input" placeholder="User" autocomplete="off">
                        </div>
                    </div>
                    <div class="usim-is-field-row">
                        <label for="is-root-username" class="usim-is-label">Root Username (@handle)</label>
                        <input type="text" id="is-root-username" class="usim-is-input" placeholder="root" autocomplete="off">
                    </div>
                    <div class="usim-is-field-row">
                        <label for="is-root-email" class="usim-is-label">Root Email</label>
                        <input type="email" id="is-root-email" class="usim-is-input" placeholder="root@example.com" autocomplete="off">
                    </div>
                    <div class="usim-is-field-row">
                        <label for="is-root-password" class="usim-is-label">Root Password</label>
                        <div class="usim-is-input-group">
                            <input type="password" id="is-root-password" class="usim-is-input" placeholder="Leave blank for default / auto-generate" autocomplete="new-password">
                            <button type="button" id="is-root-password-toggle" class="usim-is-btn is-icon" title="Show/Hide password">👁</button>
                        </div>
                    </div>
                    <p id="is-root-hint" class="usim-is-hint">Leave any field as-is to keep its default value.</p>
                </section>

                <section class="usim-is-section">
                    <div class="usim-is-section-title">Equivalent CLI Command</div>
                    <pre id="is-cli-command" class="usim-is-cli">php artisan usim:install</pre>
                </section>
            </aside>

            <main class="usim-is-center">
                <div class="usim-is-palette">
                    <span class="usim-is-palette-label">Palette:</span>
                    <button type="button" id="is-add-actor" class="usim-is-btn">+ Actor (Role)</button>
                    <button type="button" id="is-add-device" class="usim-is-btn">+ IoT Device</button>
                    <button type="button" id="is-add-personal-hint" class="usim-is-btn">+ Personal Device</button>
                    <button type="button" id="is-add-usecase" class="usim-is-btn">+ Use Case</button>
                    <button type="button" id="is-connect-toggle" class="usim-is-btn" title="Click an Actor or Device, then click a Use Case to toggle access">🔗 Connect</button>
                    <span id="is-connect-status" class="usim-is-connect-status" hidden>Select a use case to link…</span>
                </div>

                <div id="is-diagram-stage" class="usim-is-stage">
                    <svg id="is-diagram-edges" class="usim-is-edges" aria-hidden="true"></svg>

                    <div class="usim-is-diagram-grid">
                        <div class="usim-is-lane">
                            <div class="usim-is-lane-title">Human Actors</div>
                            <div id="is-lane-actors" class="usim-is-lane-items"></div>
                        </div>

                        <div class="usim-is-lane is-system">
                            <div class="usim-is-lane-title">System Boundary · Use Cases</div>
                            <div id="is-lane-usecases" class="usim-is-lane-items"></div>
                        </div>

                        <div class="usim-is-lane">
                            <div class="usim-is-lane-title">Devices &amp; IoT</div>
                            <div id="is-lane-devices" class="usim-is-lane-items"></div>
                        </div>
                    </div>
                </div>
            </main>

            <aside class="usim-is-right">
                <section class="usim-is-section">
                    <div class="usim-is-section-title">Inspector</div>
                    <div id="is-inspector" class="usim-is-inspector">
                        <p class="usim-is-hint">Click any Actor, Use Case, or Device in the diagram to inspect or edit its permissions.</p>
                    </div>
                </section>

                <section class="usim-is-section">
                    <details class="usim-is-details">
                        <summary class="usim-is-section-title is-clickable">.env Variables Preview</summary>
                        <pre id="is-env-preview" class="usim-is-env"></pre>
                    </details>
                </section>

                <section class="usim-is-section">
                    <details id="is-output-details" class="usim-is-details">
                        <summary class="usim-is-section-title is-clickable">
                            Execution Output <span id="is-output-badge" class="usim-is-badge" hidden></span>
                        </summary>
                        <pre id="is-output-log" class="usim-is-console">No command executed yet.</pre>
                    </details>
                </section>
            </aside>
        </div>

        <div id="is-exec-modal" class="usim-is-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="is-modal-title">
            <div class="usim-is-modal">
                <div class="usim-is-modal-header">
                    <strong id="is-modal-title">Run USIM Installation</strong>
                    <button type="button" id="is-modal-close" class="usim-is-btn is-ghost" aria-label="Close">✕</button>
                </div>

                <div class="usim-is-modal-body">
                    <p id="is-modal-subtitle" class="usim-is-hint">
                        Confirm root user credentials below or leave them untouched to use the default values.
                        Live progress will also stream in your terminal.
                    </p>

                    <div class="usim-is-modal-root">
                        <div class="usim-is-section-title-row">
                            <span class="usim-is-section-title">Root User</span>
                            <button type="button" id="is-modal-reset-root" class="usim-is-btn is-ghost is-xs">Reset Defaults</button>
                        </div>

                        <div class="usim-is-form-grid">
                            <div class="usim-is-field-row">
                                <label for="is-modal-root-first" class="usim-is-label">First Name</label>
                                <input type="text" id="is-modal-root-first" class="usim-is-input" placeholder="Root" autocomplete="off">
                            </div>
                            <div class="usim-is-field-row">
                                <label for="is-modal-root-last" class="usim-is-label">Last Name</label>
                                <input type="text" id="is-modal-root-last" class="usim-is-input" placeholder="User" autocomplete="off">
                            </div>
                        </div>

                        <div class="usim-is-form-grid">
                            <div class="usim-is-field-row">
                                <label for="is-modal-root-username" class="usim-is-label">Username (@handle)</label>
                                <input type="text" id="is-modal-root-username" class="usim-is-input" placeholder="root" autocomplete="off">
                            </div>
                            <div class="usim-is-field-row">
                                <label for="is-modal-root-email" class="usim-is-label">Email</label>
                                <input type="email" id="is-modal-root-email" class="usim-is-input" placeholder="root@example.com" autocomplete="off">
                            </div>
                        </div>

                        <div class="usim-is-field-row">
                            <label for="is-modal-root-password" class="usim-is-label">Password (optional)</label>
                            <div class="usim-is-input-group">
                                <input type="password" id="is-modal-root-password" class="usim-is-input" placeholder="Leave blank to keep current / auto-generate" autocomplete="new-password">
                                <button type="button" id="is-modal-password-toggle" class="usim-is-btn is-icon" title="Show/Hide password">👁</button>
                            </div>
                            <small id="is-modal-password-hint" class="usim-is-hint"></small>
                        </div>
                    </div>

                    <div id="is-modal-mail-section" class="usim-is-modal-root">
                        <div class="usim-is-section-title-row">
                            <span class="usim-is-section-title">Local Email Delivery (OTP &amp; Password Reset)</span>
                            <span id="is-mailpit-badge" class="usim-is-badge">Checking…</span>
                        </div>
                        <div class="usim-is-mail-options">
                            <label class="usim-is-toggle">
                                <input type="radio" name="is-mail-mode" id="is-mail-mode-mailpit" value="mailpit">
                                <span>
                                    <strong>Mailpit (SMTP 127.0.0.1:1025)</strong>
                                    <small>Local inbox UI at <code>http://localhost:8025</code> (requires Mailpit running)</small>
                                </span>
                            </label>
                            <label class="usim-is-toggle">
                                <input type="radio" name="is-mail-mode" id="is-mail-mode-log" value="log">
                                <span>
                                    <strong>Laravel Log (<code>MAIL_MAILER=log</code>)</strong>
                                    <small>Zero extra tools — OTP codes &amp; emails saved in <code>storage/logs/laravel.log</code> (also viewable in-app as <code>root</code>)</small>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div id="is-modal-force-row" class="usim-is-field-row">
                        <label class="usim-is-toggle">
                            <input type="checkbox" id="is-modal-force">
                            <span>
                                <strong>Force overwrite (<code>--force</code>)</strong>
                                <small>Overwrite existing published config, stubs, and icons</small>
                            </span>
                        </label>
                    </div>

                    <div id="is-modal-cli-wrap" class="usim-is-field-row">
                        <span class="usim-is-label">Command</span>
                        <pre id="is-modal-cli" class="usim-is-cli"></pre>
                    </div>

                    <div id="is-modal-warning" class="usim-is-alert is-warn" hidden></div>
                    <div id="is-modal-error" class="usim-is-alert is-error" hidden></div>
                    <div id="is-modal-success" class="usim-is-alert is-success" hidden></div>

                    <div id="is-modal-next-steps" class="usim-is-next-steps" hidden></div>

                    <div id="is-modal-console-wrap" class="usim-is-field-row" hidden>
                        <div class="usim-is-section-title-row">
                            <span id="is-modal-console-status" class="usim-is-section-title">Running…</span>
                        </div>
                        <pre id="is-modal-console" class="usim-is-console"></pre>
                    </div>
                </div>

                <div class="usim-is-modal-footer">
                    <button type="button" id="is-modal-cancel" class="usim-is-btn">Cancel</button>
                    <a id="is-modal-open-app" href="/" target="_blank" rel="noopener" class="usim-is-btn is-primary" hidden>🌐 Open App</a>
                    <button type="button" id="is-modal-finish-stop" class="usim-is-btn is-primary" hidden>✅ Finish &amp; Stop Installer</button>
                    <button type="button" id="is-modal-confirm" class="usim-is-btn is-primary">🚀 Run Install</button>
                </div>
            </div>
        </div>

        <div id="is-toast" class="usim-is-toast" hidden></div>
    </div>

    <script>
        window.__USIM_INSTALL_BOOT__ = @json($boot);
    </script>
    <script src="{{ $assetBase }}/install-studio.js"></script>
</body>

</html>
