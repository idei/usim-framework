<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Código de verificación</title>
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
            background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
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
        .message {
            font-size: 15px;
            margin-bottom: 18px;
        }
        .code-box {
            text-align: center;
            margin: 28px 0;
            padding: 20px;
            background-color: #f1f5f9;
            border: 1px dashed #94a3b8;
            border-radius: 10px;
        }
        .code {
            font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
            font-size: 36px;
            font-weight: 700;
            letter-spacing: 0.3em;
            color: #0f172a;
            padding-left: 0.3em;
        }
        .note {
            background-color: #eff6ff;
            border-left: 4px solid #2563eb;
            padding: 14px 16px;
            border-radius: 0 6px 6px 0;
            font-size: 14px;
            margin: 20px 0;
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
            <p class="message">
                Usa el siguiente código para verificar tu dirección de correo electrónico:
            </p>
            <div class="code-box">
                <span class="code">{{ $code }}</span>
            </div>
            <div class="note">
                Este código es válido por <strong>{{ $expiresMinutes }} minutos</strong>. No lo compartas con nadie.
            </div>
            <p class="message">
                Si no solicitaste este código, puedes ignorar este mensaje de forma segura.
            </p>
        </div>
        <div class="footer">
            Este es un mensaje automático de <strong>{{ $appName }}</strong>. Por favor, no respondas a este correo.
        </div>
    </div>
</body>
</html>
