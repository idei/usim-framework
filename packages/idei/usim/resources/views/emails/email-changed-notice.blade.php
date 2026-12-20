<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cambio de correo electrónico</title>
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
            padding: 36px 30px;
            color: #374151;
        }
        .warning {
            background-color: #fef3c7;
            border-left: 4px solid #d97706;
            padding: 14px 16px;
            border-radius: 0 6px 6px 0;
            font-size: 14px;
            margin: 20px 0;
            color: #78350f;
        }
        .footer {
            background-color: #f9fafb;
            padding: 20px 30px;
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
            <p>Hola <strong>{{ $userName }}</strong>,</p>
            <p>
                Te informamos que la dirección de correo asociada a tu cuenta en <strong>{{ $appName }}</strong>
                fue cambiada a <strong>{{ $newEmail }}</strong>.
            </p>
            <div class="warning">
                Si no realizaste este cambio, por favor contacta de inmediato con el administrador del sistema.
            </div>
        </div>
        <div class="footer">
            Este es un aviso automático de seguridad de <strong>{{ $appName }}</strong>.
        </div>
    </div>
</body>
</html>
