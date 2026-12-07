<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Services\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Expone el listado privado de chats y permite iniciar conversaciones con cuentas activas. */
class ConversationController extends Controller
{
    /** Abre el chat de soporte sin permitir que el cliente elija o suplante al administrador. */
    public function support(Request $request, ConversationService $service): JsonResponse
    {
        $administrator = User::query()->where('email', config('support.email'))
            ->where('is_admin', true)->where('is_active', true)->first();

        if (! $administrator) {
            return response()->json(['message' => 'El chat de soporte no está disponible en este momento. Intentá más tarde.'], 422);
        }
        if ($administrator->id === $request->user()->id) {
            return response()->json(['message' => 'Esta es la cuenta de soporte. Los reportes de otras personas aparecen en Tus chats.'], 422);
        }

        $conversation = $service->start($request->user(), $administrator);
        $conversation->load(['lowUser', 'highUser', 'latestMessage']);

        return response()->json([
            'conversation' => $service->conversationData($conversation, $request->user(), $service->circleIds($request->user())),
        ], $conversation->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    /** Indica si hay mensajes recibidos posteriores a la última lectura de su participante. */
    public function unread(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $hasUnread = Conversation::query()
            ->where(function ($query) use ($userId) {
                $query->where(fn ($low) => $low->where('user_low_id', $userId)
                    ->whereHas('messages', fn ($messages) => $messages->where('sender_id', '!=', $userId)
                        ->whereColumn('messages.id', '>', 'conversations.low_last_read_id')))
                    ->orWhere(fn ($high) => $high->where('user_high_id', $userId)
                        ->whereHas('messages', fn ($messages) => $messages->where('sender_id', '!=', $userId)
                            ->whereColumn('messages.id', '>', 'conversations.high_last_read_id')));
            })->exists();

        return response()->json(['has_unread_messages' => $hasUnread])->header('Cache-Control', 'private, no-store');
    }

    /** Confirma únicamente los mensajes que el cliente ya recibió, sin marcar otros nuevos como leídos. */
    public function read(Request $request, Conversation $conversation, ConversationService $service): JsonResponse
    {
        $service->authorize($request->user(), $conversation);
        $input = $request->validate(['message_id' => ['required', 'integer', 'min:1']]);
        $message = $conversation->messages()->findOrFail($input['message_id']);
        $column = $conversation->user_low_id === $request->user()->id ? 'low_last_read_id' : 'high_last_read_id';
        // La lectura no modifica la fecha de actividad ni puede retroceder por respuestas atrasadas.
        Conversation::query()->whereKey($conversation->id)->where($column, '<', $message->id)
            ->toBase()->update([$column => $message->id]);

        return response()->json(['read' => true])->header('Cache-Control', 'private, no-store');
    }

    /** Lista solo conversaciones propias, paginadas y ordenadas por actividad reciente. */
    public function index(Request $request, ConversationService $service): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $viewer = $request->user();
        $conversations = Conversation::query()
            ->where(fn ($query) => $query->where('user_low_id', $viewer->id)->orWhere('user_high_id', $viewer->id))
            ->with(['lowUser', 'highUser', 'latestMessage'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(20, ['*'], 'page', (int) ($input['page'] ?? 1));
        $circleIds = $service->circleIds($viewer);

        return response()->json([
            'items' => $conversations->getCollection()->map(fn (Conversation $chat) => $service->conversationData($chat, $viewer, $circleIds)),
            'page' => $conversations->currentPage(),
            'last_page' => $conversations->lastPage(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Inicia un chat sin requerir amistad y sin admitir un remitente enviado por el cliente. */
    public function store(Request $request, ConversationService $service): JsonResponse
    {
        $input = $request->validate(['user_id' => ['required', 'integer', 'min:1']]);
        $conversation = $service->start($request->user(), User::query()->findOrFail($input['user_id']));
        $conversation->load(['lowUser', 'highUser', 'latestMessage']);

        return response()->json([
            'conversation' => $service->conversationData($conversation, $request->user(), $service->circleIds($request->user())),
        ], $conversation->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }
}
