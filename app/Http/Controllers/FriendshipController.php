<?php

namespace App\Http\Controllers;

use App\Models\Friendship;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Gestiona solicitudes de amistad y las respuestas de sus participantes.
 */
class FriendshipController extends Controller
{
    /**
     * Pagina las solicitudes propias según su dirección y estado pendiente o rechazado.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'direction' => [
                'sometimes',
                Rule::in(['incoming', 'outgoing']),
            ],
            'status' => [
                'sometimes',
                Rule::in(['pending', 'rejected']),
            ],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $userId = $request->user()->id;
        $direction = $input['direction'] ?? 'incoming';

        $query = Friendship::with([
            'lowUser:id,name',
            'highUser:id,name',
        ])->where('status', $input['status'] ?? 'pending')
            ->where(function ($query) use ($userId) {
                $query->where('user_low_id', $userId)
                    ->orWhere('user_high_id', $userId);
            });

        if ($direction === 'outgoing') {
            $query->where('requested_by_id', $userId);
        } else {
            $query->where('requested_by_id', '!=', $userId);
        }

        $requests = $query->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(
                20,
                ['*'],
                'page',
                (int) ($input['page'] ?? 1)
            );

        $items = $requests->getCollection()->map(
            function (Friendship $friendship) use ($userId, $direction) {
                $person = $friendship->user_low_id === $userId
                    ? $friendship->highUser
                    : $friendship->lowUser;

                return [
                    'id' => $friendship->id,
                    'status' => $friendship->status,
                    'direction' => $direction,
                    'requested_at' => $friendship->updated_at,
                    'person' => [
                        'id' => $person->id,
                        'name' => $person->name,
                    ],
                ];
            }
        );

        return response()->json([
            'items' => $items,
            'page' => $requests->currentPage(),
            'last_page' => $requests->lastPage(),
            'total' => $requests->total(),
        ]);
    }

    /**
     * Crea o reenvía una solicitud evitando relaciones duplicadas y solicitudes a uno mismo.
     */
    public function store(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $input = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::notIn([$userId]),
                Rule::exists('users', 'id')->where('is_active', true),
            ],
        ], [
            'user_id.required' => 'Seleccioná una persona.',
            'user_id.integer' => 'La persona seleccionada no es válida.',
            'user_id.not_in' => 'No podés agregarte a tu propio círculo.',
            'user_id.exists' => 'La persona seleccionada no está disponible.',
        ]);

        $otherId = (int) $input['user_id'];
        $lowId = min($userId, $otherId);
        $highId = max($userId, $otherId);

        return DB::transaction(function () use (
            $userId,
            $lowId,
            $highId
        ) {
            // Ordena los bloqueos para solicitudes simultaneas e inversas.
            $users = User::whereIn('id', [$lowId, $highId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_unless(
                $users->count() === 2 && $users->every(fn (User $user) => $user->is_active),
                422,
                'La persona seleccionada no está disponible.'
            );

            $friendship = Friendship::where('user_low_id', $lowId)
                ->where('user_high_id', $highId)
                ->lockForUpdate()
                ->first();

            if ($friendship && $friendship->status === 'accepted') {
                return response()->json([
                    'message' => 'Esta persona ya forma parte de tu círculo.',
                ], 409);
            }

            if ($friendship && $friendship->status === 'pending') {
                $message = $friendship->requested_by_id === $userId
                    ? 'Ya enviaste una solicitud a esta persona.'
                    : 'Tenés una solicitud de esta persona. Revisala en recibidas.';

                return response()->json([
                    'message' => $message,
                ], 409);
            }

            if ($friendship) {
                $friendship->update([
                    'requested_by_id' => $userId,
                    'status' => 'pending',
                ]);
            } else {
                $friendship = Friendship::create([
                    'user_low_id' => $lowId,
                    'user_high_id' => $highId,
                    'requested_by_id' => $userId,
                    'status' => 'pending',
                ]);
            }

            app(\App\Services\PushNotifier::class)->send(
                $userId === $lowId ? $highId : $lowId, 'circle_request', $friendship->id
            );

            return response()->json([
                'id' => $friendship->id,
                'status' => $friendship->status,
                'message' => 'Enviaste la solicitud.',
            ], 201);
        }, 3);
    }

    /**
     * Acepta una solicitud recibida mediante la operación compartida de respuesta.
     */
    public function accept(
        Request $request,
        Friendship $friendship,
        ActivityRecorder $activities
    ): JsonResponse {
        return $this->respond(
            $request,
            $friendship,
            'accepted',
            $activities
        );
    }

    /**
     * Rechaza una solicitud recibida mediante la operación compartida de respuesta.
     */
    public function reject(
        Request $request,
        Friendship $friendship,
        ActivityRecorder $activities
    ): JsonResponse {
        return $this->respond(
            $request,
            $friendship,
            'rejected',
            $activities
        );
    }

    /**
     * Comprueba destinatario y estado pendiente antes de guardar la respuesta de forma atómica.
     */
    private function respond(
        Request $request,
        Friendship $friendship,
        string $status,
        ActivityRecorder $activities
    ): JsonResponse {
        return DB::transaction(function () use (
            $request,
            $friendship,
            $status,
            $activities
        ) {
            $current = Friendship::whereKey($friendship->id)
                ->lockForUpdate()
                ->firstOrFail();

            $userId = $request->user()->id;

            $isParticipant = $current->user_low_id === $userId
                || $current->user_high_id === $userId;

            abort_unless(
                $isParticipant && $current->requested_by_id !== $userId,
                403,
                'No tenés permiso para responder esta solicitud.'
            );

            if ($current->status !== 'pending') {
                return response()->json([
                    'message' => 'Esta solicitud ya fue respondida.',
                ], 409);
            }

            $current->update(['status' => $status]);

            if ($status === 'accepted') {
                $current->load([
                    'lowUser:id,name',
                    'highUser:id,name',
                ]);

                $connections = [
                    [$current->lowUser, $current->highUser],
                    [$current->highUser, $current->lowUser],
                ];

                foreach ($connections as [$owner, $person]) {
                    $activities->record(
                        $owner->id,
                        'circle.connection_accepted',
                        'Ahora ' . $person->name . ' forma parte de tu círculo.',
                        [
                            'friendship_id' => $current->id,
                            'person_id' => $person->id,
                            'person_name' => $person->name,
                        ]
                    );
                }
            }

            return response()->json([
                'id' => $current->id,
                'status' => $current->status,
                'message' => $status === 'accepted'
                    ? 'Esta persona ahora forma parte de tu círculo.'
                    : 'Rechazaste la solicitud.',
            ]);
        }, 3);
    }
}
