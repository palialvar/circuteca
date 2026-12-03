<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Services\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Permite completar o corregir la sinopsis propia sin alterar el catálogo compartido. */
class LibrarySynopsisController extends Controller
{
    /** Valida y guarda la sinopsis y su actividad en una misma transacción. */
    public function update(Request $request, LibraryItem $libraryItem, ActivityRecorder $activities): JsonResponse
    {
        abort_unless($libraryItem->user_id === $request->user()->id, 403);

        $input = $request->validate([
            'synopsis' => ['present', 'nullable', 'string', 'max:20000'],
        ], [
            'synopsis.present' => 'Ingresá la sinopsis que querés guardar.',
            'synopsis.string' => 'La sinopsis debe ser texto.',
            'synopsis.max' => 'La sinopsis no puede superar los 20000 caracteres.',
        ]);

        $item = DB::transaction(function () use ($request, $libraryItem, $input, $activities) {
            $item = LibraryItem::whereKey($libraryItem->id)
                ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $item->synopsis = trim(strip_tags($input['synopsis'] ?? ''));
            if ($item->isDirty('synopsis')) {
                $item->save();
                $item->load('book');
                $activities->record($item->user_id, 'library.synopsis_updated',
                    'Actualizaste la sinopsis de "'.$item->book->title.'".',
                    ['library_item_id' => $item->id, 'book_id' => $item->book_id]);
            }

            return $item->load(['book', 'activeCirculation', 'activeReservation']);
        }, 3);

        return response()->json($item);
    }
}
