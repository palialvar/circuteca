<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\UniqueUsername;
use App\Services\Admin\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Gestiona las cuentas desde las rutas protegidas de administración.
 */
class UserController extends Controller
{
    private const FIELDS = ['id', 'name', 'email', 'location', 'is_admin', 'is_subscriber', 'is_active', 'created_at', 'updated_at'];

    /**
     * Busca y pagina usuarios, incluyendo su rol y estado de activación.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['all', 'active', 'inactive'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ], [
            'q.string' => 'La búsqueda debe ser texto.',
            'q.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'status.in' => 'Seleccioná un estado válido.',
            'page.integer' => 'La página debe ser un número entero.',
            'page.min' => 'La página debe ser mayor o igual a 1.',
            'page.max' => 'La página solicitada supera el límite permitido.',
        ]);
        $query = User::query()->select(self::FIELDS);
        $term = $input['q'] ?? '';
        if ($term !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($fields) use ($pattern): void {
                $fields->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
            });
        }
        if (($input['status'] ?? 'all') !== 'all') {
            $query->where('is_active', $input['status'] === 'active');
        }
        $users = $query->orderByDesc('id')->paginate(20, ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json([
            'items' => $users->items(), 'page' => $users->currentPage(),
            'last_page' => $users->lastPage(), 'total' => $users->total(),
        ]);
    }

    /**
     * Devuelve los datos administrables de la cuenta seleccionada.
     */
    public function show(User $user): JsonResponse
    {
        return response()->json(['user' => $user->only(self::FIELDS)]);
    }

    /**
     * Valida los datos y crea una cuenta mediante el servicio de administración.
     */
    public function store(Request $request, UserManagementService $service): JsonResponse
    {
        $user = $service->save($request->user(), null, $this->validateUser($request));

        return response()->json(['user' => $user->only(self::FIELDS)], 201);
    }

    /**
     * Valida y actualiza la cuenta seleccionada mediante el servicio de administración.
     */
    public function update(Request $request, User $user, UserManagementService $service): JsonResponse
    {
        $updated = $service->save($request->user(), $user, $this->validateUser($request, $user));

        return response()->json(['user' => $updated->only(self::FIELDS)]);
    }

    /**
     * Activa o desactiva una cuenta respetando las restricciones de administración.
     */
    public function status(Request $request, User $user, UserManagementService $service): JsonResponse
    {
        $input = $request->validate(['is_active' => ['required', 'boolean']]);
        $updated = $service->save($request->user(), $user, $input);

        return response()->json(['user' => $updated->only(self::FIELDS)]);
    }

    /**
     * Valida los campos permitidos para crear o editar una cuenta.
     *
     * @return array<string, mixed>
     */
    private function validateUser(Request $request, ?User $user = null): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $rules = [
            'name' => ['bail', 'required', 'string', 'max:100', new UniqueUsername($user?->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'location' => ['nullable', 'string', 'max:120'],
            'is_admin' => ['required', 'boolean'],
            'is_subscriber' => ['sometimes', 'boolean'],
        ];
        if (! $user) {
            $rules['password'] = ['required', 'string', 'min:8', 'max:255', 'regex:/[0-9]/', 'confirmed'];
        }

        return $request->validate($rules, [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresá un correo electrónico válido.',
            'email.max' => 'El correo electrónico no puede superar los 255 caracteres.',
            'email.unique' => 'Este email ya está registrado.',
            'location.string' => 'La ciudad debe ser texto.',
            'location.max' => 'La ciudad no puede superar los 120 caracteres.',
            'is_admin.required' => 'Indicá si la cuenta tiene acceso de administrador.',
            'is_admin.boolean' => 'El acceso de administrador debe estar activado o desactivado.',
            'is_subscriber.boolean' => 'La suscripción debe estar activada o desactivada.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe incluir al menos un número.',
            'password.max' => 'La contraseña no puede superar los 255 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);
    }
}
