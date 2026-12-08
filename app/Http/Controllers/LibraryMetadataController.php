<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Services\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Corrige datos del ejemplar sin modificar la edición compartida. */
class LibraryMetadataController extends Controller
{
    public function update(Request $request, LibraryItem $libraryItem, ActivityRecorder $activities): JsonResponse
    {
        abort_unless($libraryItem->user_id === $request->user()->id, 403);
        $input = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            'language' => ['sometimes', 'nullable', 'string', 'max:100'],
        ], [
            'title.required' => 'Ingresá el título de tu ejemplar.',
            'title.max' => 'El título no puede superar los 500 caracteres.',
            'language.max' => 'El idioma no puede superar los 100 caracteres.',
        ]);
        abort_if($input === [], 422, 'Ingresá el título o el idioma que querés modificar.');

        $item = DB::transaction(function () use ($request, $libraryItem, $input, $activities) {
            $item = LibraryItem::whereKey($libraryItem->id)
                ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            foreach (['title', 'language'] as $field) {
                if (array_key_exists($field, $input)) {
                    $value = trim(strip_tags($input[$field] ?? ''));
                    abort_if($field === 'title' && $value === '', 422, 'Ingresá el título de tu ejemplar.');
                    $item->{'custom_'.$field} = $value ?: null;
                }
            }
            if ($item->isDirty()) {
                $item->save();
                $activities->record($item->user_id, 'library.metadata_updated',
                    'Actualizaste los datos de "'.$item->effectiveTitle().'".',
                    ['library_item_id' => $item->id, 'book_id' => $item->book_id]);
            }

            return $item->load(['book', 'activeCirculation', 'activeReservation']);
        }, 3);

        return response()->json($item);
    }
}
