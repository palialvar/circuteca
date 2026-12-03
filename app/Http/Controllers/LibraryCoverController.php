<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Services\ActivityRecorder;
use App\Services\BookCoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Administra la portada propia de un ejemplar, conservando el libro compartido. */
class LibraryCoverController extends Controller
{
    /** Guarda una imagen optimizada o restaura la portada original del catálogo. */
    public function update(Request $request, LibraryItem $libraryItem, BookCoverService $covers, ActivityRecorder $activities): JsonResponse
    {
        abort_unless($libraryItem->user_id === $request->user()->id, 403);

        $input = $request->validate([
            'remove_cover' => ['sometimes', 'boolean'],
            'cover' => ['required_unless:remove_cover,1', 'prohibited_if:remove_cover,1', 'file'],
        ], [
            'cover.required_unless' => 'Elegí una imagen de portada.',
            'cover.prohibited_if' => 'Elegí cambiar la portada o restaurar la original.',
            'cover.file' => 'La portada debe ser un archivo de imagen.',
        ]);

        $newPath = ($input['remove_cover'] ?? false) ? null : $covers->store($request->file('cover'));

        try {
            [$item, $oldPath] = DB::transaction(function () use ($libraryItem, $request, $newPath, $activities) {
                $item = LibraryItem::whereKey($libraryItem->id)
                    ->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
                $oldPath = $item->cover_path;
                $item->cover_path = $newPath;
                $item->save();
                $item->load(['book', 'activeCirculation', 'activeReservation']);
                $activities->record($item->user_id, 'library.cover_updated',
                    'Actualizaste la portada de "'.$item->book->title.'".',
                    ['library_item_id' => $item->id, 'book_id' => $item->book_id]);

                return [$item, $oldPath];
            }, 3);
        } catch (Throwable $problem) {
            $covers->delete($newPath);
            throw $problem;
        }

        $covers->delete($oldPath);

        return response()->json($item);
    }
}
