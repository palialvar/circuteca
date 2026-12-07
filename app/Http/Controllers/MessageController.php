<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\ConversationService;
use App\Services\MessageImageService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Consulta incremental de mensajes y envío autenticado de texto sin archivos adjuntos. */
class MessageController extends Controller
{
    /** Trae los últimos 50 mensajes o una tanda anterior/nueva sin descargar todo el historial. */
    public function index(Request $request, Conversation $conversation, ConversationService $service): JsonResponse
    {
        $service->authorize($request->user(), $conversation);
        $input = $request->validate([
            'before_id' => ['sometimes', 'integer', 'min:1', 'prohibits:after_id'],
            'after_id' => ['sometimes', 'integer', 'min:0', 'prohibits:before_id'],
        ]);

        $query = $conversation->messages();
        $incremental = array_key_exists('after_id', $input);
        if ($incremental) {
            $query->where('id', '>', $input['after_id']);
        } elseif (isset($input['before_id'])) {
            $query->where('id', '<', $input['before_id']);
        }
        $batch = $query->orderBy('id', $incremental ? 'asc' : 'desc')->limit(51)->get();
        $items = $batch->take(50);
        if (! $incremental) {
            $items = $items->reverse();
        }
        $conversation->load(['lowUser', 'highUser', 'latestMessage']);

        return response()->json([
            'conversation' => $service->conversationData($conversation, $request->user(), $service->circleIds($request->user())),
            'items' => $items->values()->map(fn (Message $message) => $service->messageData($message)),
            'has_more' => $batch->count() > 50,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Valida el contenido y una clave de reintento para evitar envíos duplicados. */
    public function store(Request $request, Conversation $conversation, ConversationService $service): JsonResponse
    {
        $service->authorize($request->user(), $conversation);
        $input = $request->validate([
            'body' => ['nullable', 'required_without:image', 'string', 'max:2000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=6000,max_height=6000'],
            'client_id' => ['required', 'uuid'],
        ], [
            'body.required_without' => 'Escribí un mensaje o adjuntá una imagen antes de enviarlo.',
            'image.file' => 'No se pudo recibir la imagen.',
            'image.uploaded' => 'No se pudo subir la imagen. El máximo es 8 MB.',
            'image.image' => 'Seleccioná una imagen válida.',
            'image.mimes' => 'La imagen debe ser JPG, PNG o WebP.',
            'image.max' => 'La imagen no puede superar los 8 MB.',
            'image.dimensions' => 'La imagen no puede superar los 6000 píxeles por lado.',
            'body.string' => 'El mensaje debe ser texto.',
            'body.max' => 'El mensaje no puede superar los 2000 caracteres.',
            'client_id.required' => 'No pudimos identificar el envío. Recargá la página.',
            'client_id.uuid' => 'El identificador del envío no es válido. Recargá la página.',
        ]);
        if ($request->hasFile('image')) {
            $size = getimagesize($request->file('image')->getPathname());
            if (! $size || $size[0] * $size[1] > 24000000) {
                throw \Illuminate\Validation\ValidationException::withMessages(['image' => 'La imagen no puede superar los 24 megapíxeles.']);
            }
        }
        $message = $service->send($request->user(), $conversation, $input);

        return response()->json(['message' => $service->messageData($message)], $message->wasRecentlyCreated ? 201 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
    /** Comprueba la sesión y la participación antes de entregar una imagen privada. */
    public function image(Request $request, Message $message, ConversationService $service, MessageImageService $images): StreamedResponse
    {
        $service->authorize($request->user(), $message->conversation);
        return $images->response($message->image_path, $message->image_disk);
    }

}
