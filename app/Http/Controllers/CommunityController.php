<?php

namespace App\Http\Controllers;

use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\User;
use App\Services\CommunityImageService;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Feed exclusivo: valida contenido, protege archivos y limita la moderación al autor o al administrador. */
class CommunityController extends Controller
{
    /** Consulta publicaciones recientes sin exponer correos ni rutas del almacenamiento. */
    public function index(Request $request): JsonResponse
    {
        $page = $this->page($request);
        $posts = CommunityPost::with('user')->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->withCount(['comments' => fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_active', true))])
            ->orderByDesc('id')->paginate(10, ['*'], 'page', $page);
        return response()->json([
            'items' => $posts->getCollection()->map(fn ($post) => $this->postData($post, $request->user())),
            'page' => $posts->currentPage(), 'last_page' => $posts->lastPage(), 'total' => $posts->total(),
        ]);
    }

    /** Optimiza la imagen y elimina el archivo si falla el registro de la publicación. */
    public function store(Request $request, CommunityImageService $images): JsonResponse
    {
        $input = $request->validate([
            'body' => ['nullable', 'required_without:image', 'string', 'max:5000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=6000,max_height=6000'],
        ], [
            'body.required_without' => 'Escribí una publicación o adjuntá una imagen.',
            'body.max' => 'La publicación no puede superar los 5000 caracteres.',
            'image.uploaded' => 'No se pudo subir la imagen. El máximo es 8 MB.',
            'image.image' => 'Elegí una imagen válida.',
            'image.mimes' => 'La imagen debe ser JPG, PNG o WebP.',
            'image.max' => 'La imagen no puede superar los 8 MB.',
            'image.dimensions' => 'La imagen no puede superar los 6000 píxeles por lado.',
        ]);
        $path = $disk = null;
        if ($request->hasFile('image')) {
            $size = getimagesize($request->file('image')->getPathname());
            if (! $size || $size[0] * $size[1] > 24000000) {
                throw ValidationException::withMessages(['image' => 'La imagen no puede superar los 24 megapíxeles.']);
            }
            $disk = $images->diskName();
            $path = $images->store($request->file('image'), $disk);
        }
        try {
            $post = DB::transaction(function () use ($input, $path, $disk, $request) {
                $post = new CommunityPost(['body' => $input['body'] ?? null, 'image_path' => $path, 'image_disk' => $disk]);
                $post->forceFill(['user_id' => $request->user()->id])->save();
                return $post;
            });
        } catch (Throwable $error) {
            if ($path) $images->delete($path, $disk);
            throw $error;
        }
        $post->load('user')->loadCount('comments');
        return response()->json(['post' => $this->postData($post, $request->user())], 201);
    }

    /** Borra los comentarios en cascada y limpia la imagen después de confirmar la transacción. */
    public function destroy(Request $request, CommunityPost $post, CommunityImageService $images): Response
    {
        $this->authorizeAuthor($request->user(), $post->user_id);
        DB::transaction(fn () => $post->delete());
        if ($post->image_path) $images->delete($post->image_path, $post->image_disk);
        return response()->noContent();
    }

    /** Entrega imágenes solo a miembros habilitados y si el autor sigue activo. */
    public function image(CommunityPost $post, CommunityImageService $images): Response
    {
        $this->visiblePost($post);
        return $images->response($post->image_path, $post->image_disk);
    }

    /** Pagina los comentarios desde el más reciente. */
    public function comments(Request $request, CommunityPost $post): JsonResponse
    {
        $this->visiblePost($post);
        $comments = $post->comments()->with('user')->whereHas('user', fn ($user) => $user->where('is_active', true))
            ->orderByDesc('id')->paginate(10, ['*'], 'page', $this->page($request));
        return response()->json([
            'items' => $comments->getCollection()->map(fn ($comment) => $this->commentData($comment, $request->user())),
            'page' => $comments->currentPage(), 'last_page' => $comments->lastPage(), 'total' => $comments->total(),
        ]);
    }

    /** Registra texto sin aceptar un autor enviado por el navegador. */
    public function comment(Request $request, CommunityPost $post): JsonResponse
    {
        $this->visiblePost($post);
        $input = $request->validate(['body' => ['required', 'string', 'max:2000']], [
            'body.required' => 'Escribí un comentario.',
            'body.max' => 'El comentario no puede superar los 2000 caracteres.',
        ]);
        $comment = $post->comments()->create(['body' => $input['body'], 'user_id' => $request->user()->id]);
        $comment->load('user');
        return response()->json(['comment' => $this->commentData($comment, $request->user())], 201);
    }

    /** Permite eliminar comentarios propios o moderarlos como administrador. */
    public function destroyComment(Request $request, CommunityComment $comment): Response
    {
        $this->authorizeAuthor($request->user(), $comment->user_id);
        $comment->delete();
        return response()->noContent();
    }

    /** Muestra la foto de autores que participan en Comunidad, sin publicar el bucket. */
    public function photo(User $user, ProfilePhotoService $photos): Response
    {
        abort_unless($user->is_active && (CommunityPost::where('user_id', $user->id)->exists()
            || CommunityComment::where('user_id', $user->id)->whereHas('post.user', fn ($query) => $query->where('is_active', true))->exists()), 404);
        return $photos->response($user->photo_path);
    }

    /** Valida la página antes de consultar la base. */
    private function page(Request $request): int
    {
        return $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']])['page'] ?? 1;
    }

    private function visiblePost(CommunityPost $post): void
    {
        abort_unless($post->user?->is_active, 404);
    }

    private function authorizeAuthor(User $user, int $authorId): void
    {
        abort_unless($user->is_admin || $user->id === $authorId, 403, 'Solo podés eliminar tu propio contenido.');
    }

    /** Datos públicos dentro de la comunidad; excluye email y ubicación. */
    private function authorData(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name,
            'photo_url' => $user->photo_path ? route('api.community.photo', $user, false).'?v='.$user->updated_at->timestamp : null];
    }

    private function postData(CommunityPost $post, User $viewer): array
    {
        return ['id' => $post->id, 'body' => $post->body, 'author' => $this->authorData($post->user),
            'image_url' => $post->image_path ? route('api.community.posts.image', $post, false) : null,
            'created_at' => $post->created_at->toIso8601String(), 'comments_count' => $post->comments_count,
            'can_delete' => $viewer->is_admin || $viewer->id === $post->user_id];
    }

    private function commentData(CommunityComment $comment, User $viewer): array
    {
        return ['id' => $comment->id, 'body' => $comment->body, 'author' => $this->authorData($comment->user),
            'created_at' => $comment->created_at->toIso8601String(),
            'can_delete' => $viewer->is_admin || $viewer->id === $comment->user_id];
    }
}
