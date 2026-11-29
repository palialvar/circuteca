Circuteca
{{ $emailLabel }}

{{ $greeting }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@if (! empty($actionText))
{{ $actionText }}: {{ $actionUrl }}

@endif
@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ $salutation }}

@if (! empty($actionText))
Si no podés abrir el botón «{{ $actionText }}», copiá y pegá este enlace en tu navegador:
{{ $actionUrl }}

@endif
Tus libros ya tienen comunidad.
Este correo se envía automáticamente. No respondas a esta dirección.
© {{ now()->year }} Circuteca
{{ rtrim(config('frontend.url'), '/') }}
