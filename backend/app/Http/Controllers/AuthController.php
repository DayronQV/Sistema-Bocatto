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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Gestiona el acceso de las cuentas dentro del negocio identificado. */
class AuthController extends Controller
{
    /** Entrega el token CSRF asociado a la sesión del navegador. */
    public function csrf(Request $request): JsonResponse
    {
        return response()->json(['data' => ['csrf_token' => $request->session()->token()]])
            ->header('Cache-Control', 'no-store');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $guard = Auth::guard('web');
        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $guard->setRememberDuration(60 * 24 * 30);

        if (! $guard->attempt([
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'is_active' => true,
        ], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'El correo o la contraseña no son correctos.',
            ]);
        }

        $user = $guard->user();
        $this->refreshSession($request, $user);

        return (new UserResource($user))->response()->header('Cache-Control', 'no-store, private');
    }

    /** El registro público siempre crea un cliente, nunca una cuenta del personal. */
    public function register(CreateAccountRequest $request): JsonResponse
    {
        if (Auth::check()) {
            abort(409, 'Cierra tu sesión antes de registrar otra cuenta.');
        }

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

        Auth::login($user);
        $this->refreshSession($request, $user);

        return (new UserResource($user))->response()->setStatusCode(201)
            ->header('Cache-Control', 'no-store, private');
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

        Auth::guard('web')->setUser($user);
        if ($user->wasChanged('email')) {
            $this->refreshSession($request, $user);
        }

        return (new UserResource($user))->response()->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user !== null) {
            $this->discardUnpaidSelection($user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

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

    /** Cambia la propia clave y revoca las demás sesiones de esa cuenta. */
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

        Auth::guard('web')->setUser($user);
        $this->refreshSession($request, $user);

        return response()->json(['data' => ['message' => 'Contraseña actualizada correctamente.']]);
    }

    /** Renueva el identificador para impedir que se reutilice una sesión anterior. */
    private function refreshSession(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put('auth_version', $user->auth_version);
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->password));
    }
}
