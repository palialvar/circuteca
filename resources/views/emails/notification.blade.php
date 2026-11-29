@php
    $frontendUrl = rtrim(config('frontend.url'), '/');
@endphp
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .email-shell { padding: 24px 12px !important; }
            .email-card { width: 100% !important; }
            .email-content { padding: 28px 24px !important; }
            .email-heading { font-size: 26px !important; }
            .email-button { box-sizing: border-box; width: 100% !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#FAF7F0; color:#30352A; font-family:'Nunito Sans',Arial,sans-serif; -webkit-text-size-adjust:100%;">
    <div style="display:none; font-size:1px; line-height:1px; max-height:0; max-width:0; overflow:hidden; mso-hide:all;">{{ $subject }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#FAF7F0" style="width:100%; background-color:#FAF7F0;">
        <tr>
            <td class="email-shell" align="center" style="padding:40px 20px;">
                <table class="email-card" role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:600px;">
                    <tr>
                        <td align="center" style="padding:0 0 28px;">
                            <a href="{{ $frontendUrl }}" style="color:#4A5E2D; text-decoration:none;">
                                <img src="{{ $frontendUrl }}/logo.png" alt="Circuteca" width="220" border="0" style="display:block; width:220px; max-width:100%; height:auto;">
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-content" bgcolor="#F0ECE3" style="padding:36px 40px; background-color:#F0ECE3; border-top:5px solid #4A5E2D; border-radius:12px;">
                            <p style="margin:0 0 16px; color:#D96C4F; font-size:13px; font-weight:700; letter-spacing:1px;">{{ $emailLabel }}</p>
                            <h1 class="email-heading" style="margin:0 0 24px; color:#4A5E2D; font-size:30px; line-height:1.25; font-weight:800; overflow-wrap:anywhere;">{{ $greeting }}</h1>

                            @foreach ($introLines as $line)
                                <p style="margin:0 0 18px; color:#30352A; font-size:16px; line-height:1.65; overflow-wrap:anywhere;">{{ $line }}</p>
                            @endforeach

                            @if (! empty($actionText))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td align="center" style="padding:12px 0 30px;">
                                            <a class="email-button" href="{{ $actionUrl }}" style="display:inline-block; max-width:100%; padding:17px 24px; border:1px solid #4A5E2D; border-radius:9px; background-color:#4A5E2D; color:#FFFFFF; font-size:18px; font-weight:700; line-height:1.4; text-align:center; text-decoration:none; mso-padding-alt:17px 24px;">{{ $actionText }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @foreach ($outroLines as $line)
                                <p style="margin:0 0 18px; color:#30352A; font-size:16px; line-height:1.65; overflow-wrap:anywhere;">{{ $line }}</p>
                            @endforeach

                            <p style="margin:12px 0 0; color:#4A5E2D; font-size:16px; line-height:1.65; font-weight:700;">{{ $salutation }}</p>

                            @if (! empty($actionText))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
                                    <tr>
                                        <td style="padding-top:20px; border-top:1px solid #D8D3C9;">
                                            <p style="margin:0 0 8px; color:#30352A; font-size:13px; line-height:1.6;">Si no podés abrir el botón «{{ $actionText }}», copiá y pegá este enlace en tu navegador:</p>
                                            <p style="margin:0; font-size:13px; line-height:1.6; word-break:break-all; overflow-wrap:anywhere;"><a href="{{ $actionUrl }}" style="color:#4A5E2D; text-decoration:underline; word-break:break-all;">{{ $actionUrl }}</a></p>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:24px 16px 0;">
                            <p style="margin:0 0 8px; color:#4A5E2D; font-size:14px; line-height:1.5; font-weight:700;">Tus libros ya tienen comunidad.</p>
                            <p style="margin:0 0 8px; color:#30352A; font-size:12px; line-height:1.6;">Este correo se envía automáticamente. No respondas a esta dirección.</p>
                            <p style="margin:0; color:#30352A; font-size:12px; line-height:1.6;">© {{ now()->year }} <a href="{{ $frontendUrl }}" style="color:#4A5E2D; text-decoration:underline;">Circuteca</a></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
