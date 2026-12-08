<?php

namespace App\Http\Controllers;

use App\Http\Requests\BusinessRequest;
use App\Http\Requests\UpdateBusinessRequest;
use App\Http\Resources\BusinessResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantLogos;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** El superadministrador registra negocios, edita sus datos y los suspende o reactiva. */
class PlatformBusinessController extends Controller
{
    public function __construct(private TenantLogos $logos) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $query = Tenant::query()->orderByDesc('id')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $query->where(fn ($query) => $query->whereRaw('lower(name) like ?', [$term])
                    ->orWhereRaw('lower(slug) like ?', [$term])
                    ->orWhereRaw('lower(coalesce(city, \'\')) like ?', [$term]));
            })
            ->when(in_array($status, ['active', 'suspended'], true), fn ($query) => $query->where('is_active', $status === 'active'));

        $page = $query->paginate(10)->withQueryString();
        $this->attachStaff($page->getCollection());

        return BusinessResource::collection($page)->additional([
            'summary' => [
                'total' => Tenant::query()->count(),
                'active' => Tenant::query()->where('is_active', true)->count(),
                'suspended' => Tenant::query()->where('is_active', false)->count(),
            ],
        ]);
    }

    public function show(Tenant $tenant): BusinessResource
    {
        $this->attachStaff(collect([$tenant]));

        return new BusinessResource($tenant);
    }

    public function store(BusinessRequest $request): JsonResponse
    {
        $logoPath = null;

        try {
            $tenant = DB::transaction(function () use ($request, &$logoPath): Tenant {
                $tenant = new Tenant($request->safe()->only(['name', 'slug', 'tax_id', 'contact_email', 'contact_phone', 'address', 'city']));
                $tenant->is_active = true;
                $tenant->save();

                if ($request->hasFile('logo')) {
                    $logoPath = $this->logos->store($request->file('logo'), $tenant);
                    $tenant->logo_path = $logoPath;
                    $tenant->save();
                }

                app(TenantContext::class)->run($tenant, function () use ($request): void {
                    $admin = new User([
                        'name' => $request->validated('admin_name'),
                        'email' => $request->validated('admin_email'),
                        'password' => $request->validated('admin_password'),
                    ]);
                    $admin->role = 'admin';
                    $admin->is_active = true;
                    $admin->save();
                });

                return $tenant->refresh();
            });
        } catch (Throwable $exception) {
            $this->logos->delete($logoPath);
            throw $exception;
        }

        Log::info('business.created', ['platform_admin_id' => $request->user()?->id, 'tenant_id' => $tenant->id]);
        $this->attachStaff(collect([$tenant]));

        return (new BusinessResource($tenant))->response()->setStatusCode(201);
    }

    /** Si falla la base se elimina el logo nuevo; el anterior se conserva hasta confirmar. */
    public function update(UpdateBusinessRequest $request, Tenant $tenant): JsonResponse
    {
        $newPath = $request->hasFile('logo') ? $this->logos->store($request->file('logo'), $tenant) : null;
        $oldPath = null;

        try {
            $tenant = DB::transaction(function () use ($request, $tenant, $newPath, &$oldPath): Tenant {
                $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $tenant->fill($request->safe()->only(['name', 'tax_id', 'contact_email', 'contact_phone', 'address', 'city']));

                if ($request->has('is_active')) {
                    $tenant->is_active = $request->boolean('is_active');
                }
                if ($newPath !== null || $request->boolean('remove_logo')) {
                    $oldPath = $tenant->logo_path;
                    $tenant->logo_path = $newPath;
                }
                $tenant->save();

                return $tenant->refresh();
            });
        } catch (Throwable $exception) {
            $this->logos->delete($newPath);
            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $newPath) {
            $this->logos->delete($oldPath);
        }
        Log::info('business.updated', [
            'platform_admin_id' => $request->user()?->id, 'tenant_id' => $tenant->id, 'is_active' => $tenant->is_active,
        ]);
        $this->attachStaff(collect([$tenant]));

        return (new BusinessResource($tenant))->response();
    }

    /**
     * Cuenta el personal y localiza al administrador más antiguo de cada negocio.
     * Es una lectura agregada entre negocios, por eso no pasa por los modelos con alcance de negocio.
     *
     * @param  Collection<int, Tenant>  $tenants
     */
    private function attachStaff($tenants): void
    {
        $staff = DB::table('users')
            ->whereIn('tenant_id', $tenants->pluck('id'))
            ->whereIn('role', User::STAFF_ROLES)
            ->orderBy('id')
            ->get(['tenant_id', 'name', 'email', 'role'])
            ->groupBy('tenant_id');

        foreach ($tenants as $tenant) {
            $members = $staff->get($tenant->id, collect());
            $owner = $members->firstWhere('role', 'admin');
            $tenant->setAttribute('staff_count', $members->count());
            $tenant->setAttribute('owner', $owner ? ['name' => $owner->name, 'email' => $owner->email] : null);
        }
    }
}
