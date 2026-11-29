<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Circuteca</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=nunito-sans:400,600,700,800&display=swap" rel="stylesheet">
        @vite('resources/js/app.js')
    </head>
    <body>
        <div id="app"></div>
        <noscript>Necesit&aacute;s habilitar JavaScript para usar Circuteca.</noscript>
    </body>
</html>
