<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\CreateAccountRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use App\Services\AccessTokens;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Gestiona el acceso de las cuentas dentro del negocio identificado mediante tokens Bearer (Sanctum). */
class AuthController extends Controller
{
    private static ?string $timingPad = null;

    public function __construct(private readonly AccessTokens $tokens) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authenticate($request->validated('email'), $request->validated('password'));

        // El acceso de la tienda es solo para clientes. Se avisa únicamente tras validar la contraseña, para no
        // revelar a quien no la conoce qué correos son del personal.
        if ($user->role !== 'customer') {
            throw ValidationException::withMessages([
                'role' => 'Esta cuenta es del personal del negocio. Ingresa por el acceso de negocios de la plataforma.',
            ]);
        }

        return $this->tokens->respond($user, new UserResource($user), $request->boolean('remember'));
    }

    /**
     * Comprueba las credenciales de una cuenta activa del negocio actual (y, si se indica, de ciertos roles).
     * Siempre calcula un hash para que el tiempo de respuesta no revele si el correo existe.
     *
     * @param  list<string>|null  $roles
     * @param  bool  $passwordVerified  La contraseña ya se comprobó contra esta cuenta (acceso central): no se repite el hash.
     */
    public function authenticate(string $email, string $password, ?array $roles = null, bool $passwordVerified = false): User
    {
        $user = User::query()
            ->where('email', mb_strtolower(trim($email)))
            ->where('is_active', true)
            ->when($roles !== null, fn ($query) => $query->whereIn('role', $roles))
            ->first();

        $valid = $passwordVerified && $user !== null
            || Hash::check($password, $user?->password ?? (self::$timingPad ??= Hash::make('relleno-de-tiempo')));

        if ($user === null || ! $valid) {
            throw ValidationException::withMessages([
                'email' => 'El correo o la contraseña no son correctos.',
            ]);
        }

        return $user;
    }

    /** El registro público siempre crea un cliente, nunca una cuenta del personal. */
    public function register(CreateAccountRequest $request): JsonResponse
    {
        try {
            $user = new User($request->safe()->only(['name', 'email', 'password']));
            $user->role = 'customer';
            $user->is_active = true;
            $user->save();
            $user->refresh();
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'users_tenant_id_email_unique') {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo ya está registrado en este negocio.']);
        }

        return $this->tokens->respond($user, new UserResource($user), false, 201);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /** Guarda el perfil propio y protege el cambio de correo con la contraseña actual. */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        try {
            $user = DB::transaction(function () use ($request): User {
                $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $user->fill($request->safe()->only(['name', 'email']));

                if ($user->isDirty('email')) {
                    if (! Hash::check((string) $request->validated('current_password'), $user->password)) {
                        throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
                    }

                    $user->email_verified_at = null;
                    $user->remember_token = Str::random(60);
                    $user->auth_version++;
                }

                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index !== 'users_tenant_id_email_unique') {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'El correo ya está registrado en este negocio.']);
        }

        if ($user->wasChanged('email')) {
            $this->tokens->rotate($request->user(), $user);
        }

        return (new UserResource($user))->response()->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->discardUnpaidSelection($user);
        $this->tokens->revokeCurrent($user);

        return response()->json(['data' => ['message' => 'Sesión cerrada correctamente.']]);
    }

    /**
     * Al cerrar sesión se descarta la selección no comprada: se vacía el carrito del
     * cliente y se cancela su pedido pendiente sin pagar. Solo un pago aprobado conserva
     * el pedido, de modo que una selección no reaparece al volver a entrar más tarde.
     */
    private function discardUnpaidSelection(User $user): void
    {
        if ($user->role !== 'customer' || ! Schema::hasTable('carts')) {
            return;
        }

        DB::transaction(function () use ($user): void {
            $cart = Cart::where('user_id', $user->id)->lockForUpdate()->first();
            if ($cart === null) {
                return;
            }

            Order::where('cart_id', $cart->id)->whereNull('superseded_at')
                ->whereIn('payment_status', ['pending', 'failed'])
                ->lockForUpdate()->get()
                ->each(function (Order $order): void {
                    $order->superseded_at = now();
                    $order->save();
                });

            if ($cart->items()->exists()) {
                $cart->items()->delete();
                $cart->revision++;
                $cart->save();
            }
        });
    }

    /** Cambia la propia clave y revoca los demás tokens de esa cuenta. */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if (! Hash::check($request->validated('current_password'), $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
            }

            $user->password = $request->validated('password');
            $user->remember_token = Str::random(60);
            $user->auth_version++;
            $user->save();

            return $user;
        });

        $this->tokens->rotate($request->user(), $user);

        return response()->json(['data' => ['message' => 'Contraseña actualizada correctamente.']]);
    }
}
