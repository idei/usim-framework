<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('usim::permissions_changed.mail.subject', ['app' => $appName]) }}</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8fafc;
            margin: 0;
            padding: 20px;
            line-height: 1.6;
        }
        .container {
            max-width: 560px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #0f172a 0%, #334155 100%);
            color: #ffffff;
            padding: 26px 30px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 500;
        }
        .content {
            padding: 32px 30px;
            color: #374151;
        }
        .section {
            margin: 16px 0;
            padding: 12px 16px;
            border-radius: 8px;
            background-color: #f1f5f9;
        }
        .section-added {
            border-left: 4px solid #16a34a;
            background-color: #f0fdf4;
        }
        .section-removed {
            border-left: 4px solid #dc2626;
            background-color: #fef2f2;
        }
        .section-title {
            margin: 0 0 6px 0;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #1e293b;
        }
        .section ul {
            margin: 0;
            padding-left: 18px;
            font-size: 14px;
        }
        .meta {
            font-size: 13px;
            color: #64748b;
            margin-top: 16px;
        }
        .cta-wrap {
            text-align: center;
            margin-top: 24px;
        }
        .cta {
            display: inline-block;
            padding: 10px 22px;
            background-color: #0f172a;
            color: #ffffff !important;
            text-decoration: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
        }
        .footer {
            background-color: #f9fafb;
            padding: 18px 30px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
            color: #6b7280;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>{{ $appName }}</h1>
        </div>
        <div class="content">
            <p>{{ __('usim::permissions_changed.mail.greeting', ['name' => $userName]) }}</p>
            <p>
                @if(!empty($roleLabel))
                    {{ __('usim::permissions_changed.mail.intro_role', ['role' => $roleLabel, 'app' => $appName]) }}
                @elseif(!empty($unitName))
                    {{ __('usim::permissions_changed.mail.intro_unit', ['unit' => $unitName, 'app' => $appName]) }}
                @else
                    {{ __('usim::permissions_changed.mail.intro', ['app' => $appName]) }}
                @endif
            </p>

            @if(!empty($addedRoles))
                <div class="section section-added">
                    <p class="section-title">{{ __('usim::permissions_changed.mail.added_roles') }}</p>
                    <ul>
                        @foreach($addedRoles as $role)
                            <li>{{ $role }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($removedRoles))
                <div class="section section-removed">
                    <p class="section-title">{{ __('usim::permissions_changed.mail.removed_roles') }}</p>
                    <ul>
                        @foreach($removedRoles as $role)
                            <li>{{ $role }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($addedPermissions))
                <div class="section section-added">
                    <p class="section-title">{{ __('usim::permissions_changed.mail.added_permissions') }}</p>
                    <ul>
                        @foreach($addedPermissions as $permission)
                            <li>{{ $permission }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($removedPermissions))
                <div class="section section-removed">
                    <p class="section-title">{{ __('usim::permissions_changed.mail.removed_permissions') }}</p>
                    <ul>
                        @foreach($removedPermissions as $permission)
                            <li>{{ $permission }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($changedByName))
                <p class="meta">{{ __('usim::permissions_changed.mail.changed_by', ['actor' => $changedByName]) }}</p>
            @endif

            @if(!empty($appUrl))
                <div class="cta-wrap">
                    <a class="cta" href="{{ $appUrl }}">{{ __('usim::permissions_changed.mail.cta', ['app' => $appName]) }}</a>
                </div>
            @endif
        </div>
        <div class="footer">
            {{ __('usim::permissions_changed.mail.footer', ['app' => $appName]) }}
        </div>
    </div>
</body>
</html>
