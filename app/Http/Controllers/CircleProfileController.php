<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CircleAccessService;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Permite consultar los datos de perfil autorizados dentro del círculo.
 */
class CircleProfileController extends Controller
{
    /**
     * Autoriza la relación y devuelve el perfil permitido del miembro seleccionado.
     */
    public function show(
        Request $request,
        User $user,
        CircleAccessService $access
    ): JsonResponse {
        $access->authorize($request->user(), $user);

        $photoUrl = null;

        if ($user->photo_path) {
            $photoUrl = url('/api/circle/'.$user->id.'/photo')
                .'?v='
                .$user->updated_at->getTimestamp();
        }

        return response()->json([
            'person' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'location' => $user->location,
                'photo_url' => $photoUrl,
            ],
        ]);
    }

    /**
     * Autoriza la relación antes de servir la foto privada del miembro.
     */
    public function photo(
        Request $request,
        User $user,
        CircleAccessService $access,
        ProfilePhotoService $photos
    ): StreamedResponse {
        $access->authorize($request->user(), $user);

        return $photos->response($user->photo_path);
    }
}
