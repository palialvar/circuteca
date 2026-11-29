<?php

namespace App\Http\Controllers;

use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la foto de perfil propia desde el almacenamiento privado.
 */
class ProfilePhotoController extends Controller
{
    /**
     * Obtiene la foto de la cuenta autenticada sin aceptar un identificador de otro usuario.
     */
    public function show(Request $request, ProfilePhotoService $photos): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user, 401);

        return $photos->response($user->photo_path);
    }
}
