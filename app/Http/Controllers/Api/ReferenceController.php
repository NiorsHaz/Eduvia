<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Rules\TenantExists;
use App\Support\ReferenceRegistry;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use App\Support\Tenancy\TenantTables;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class ReferenceController extends Controller
{
    public function __construct(private readonly ReferenceRegistry $registry) {}

    public function index(string $resource, Request $request)
    {
        $config = $this->registry->get($resource);
        $this->authorizeAction($config['read'] ?? $config['write']);

        $query = DB::table($config['table']);

        // Tenant isolation: constrain reads on tenant tables to the active school.
        if (in_array($config['table'], TenantTables::all(), true)) {
            $query->where('school_id', app(TenantContext::class)->id());
        }

        if ($request->filled('q') && ! empty($config['search'])) {
            $term = '%'.$request->string('q').'%';
            $query->where(function ($q) use ($config, $term) {
                foreach ($config['search'] as $column) {
                    $q->orWhere($column, 'like', $term);
                }
            });
        }

        foreach ($config['filters'] ?? [] as $param) {
            if ($request->filled($param)) {
                $query->where($param, $request->input($param));
            }
        }

        $sort = $request->input('sort', $config['sort'] ?? 'id');
        $allowedSorts = array_merge(['id'], $config['fields'], [$config['sort'] ?? 'id']);
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = $config['sort'] ?? 'id';
        }

        $dir = strtolower((string) $request->input('dir', $config['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = min(500, max(1, (int) $request->input('per_page', 50)));

        return $query->orderBy($sort, $dir)->paginate($perPage);
    }

    public function store(string $resource, Request $request)
    {
        $config = $this->registry->get($resource);
        $this->authorizeAction($config['write']);

        $data = $this->validated($config, $request);

        // Tenant scoping: every tenant table row carries a NOT NULL school_id.
        if (in_array($config['table'], TenantTables::all(), true) && ! isset($data['school_id'])) {
            $id = app(TenantContext::class)->id();

            if ($id === null) {
                throw new TenantNotResolved('No tenant context is resolved when creating a tenant-scoped reference record.');
            }

            $data['school_id'] = $id;
        }

        $id = DB::table($config['table'])->insertGetId($data);
        $row = DB::table($config['table'])->where($config['id'] ?? 'id', $id)->first();

        activity('administration')->withProperties(['resource' => $resource, 'id' => $id])->log("{$resource}.created");

        return response()->json($row, 201);
    }

    public function update(string $resource, string|int $id, Request $request)
    {
        $config = $this->registry->get($resource);
        $this->authorizeAction($config['write']);

        $key = $config['id'] ?? 'id';
        $query = DB::table($config['table'])->where($key, $id);
        if (in_array($config['table'], TenantTables::all(), true)) {
            $query->where('school_id', app(TenantContext::class)->id());
        }
        $exists = $query->exists();
        abort_unless($exists, 404);

        $data = $this->validated($config, $request);

        $updateQuery = DB::table($config['table'])->where($key, $id);
        if (in_array($config['table'], TenantTables::all(), true)) {
            $updateQuery->where('school_id', app(TenantContext::class)->id());
        }
        $updateQuery->update($data);
        activity('administration')->withProperties(['resource' => $resource, 'id' => $id])->log("{$resource}.updated");

        $fetchQuery = DB::table($config['table'])->where($key, $id);
        if (in_array($config['table'], TenantTables::all(), true)) {
            $fetchQuery->where('school_id', app(TenantContext::class)->id());
        }

        return $fetchQuery->first();
    }

    public function destroy(string $resource, string|int $id)
    {
        $config = $this->registry->get($resource);
        $this->authorizeAction($config['write']);

        $key = $config['id'] ?? 'id';

        try {
            $deleteQuery = DB::table($config['table'])->where($key, $id);
            if (in_array($config['table'], TenantTables::all(), true)) {
                $deleteQuery->where('school_id', app(TenantContext::class)->id());
            }
            $deleteQuery->delete();
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'id' => 'This record is referenced by other data and cannot be deleted.',
            ]);
        }

        activity('administration')->withProperties(['resource' => $resource, 'id' => $id])->log("{$resource}.deleted");

        return response()->noContent();
    }

    private function validated(array $config, Request $request): array
    {
        // Scope exists: checks on tenant tables to the active school so a request
        // cannot reference another tenant's record.
        $rules = [];
        foreach ($config['rules'] ?? [] as $field => $rule) {
            $rules[$field] = $this->scopeExistsRules($rule);
        }

        // Unique codes are scoped to their own table and tenant.
        if (isset($config['fields']) && in_array('code', $config['fields'], true) && $this->hasUniqueCode($config['table'])) {
            $rule = Rule::unique($config['table'], 'code')->ignore($request->route('id'));
            $this->scopeUniqueToTenant($rule, $config['table']);
            $rules['code'] = ['required', 'string', 'max:40', $rule];
        }

        // Uniqueness declared per resource: a duplicate name, a member listed twice in
        // a committee, a repeated decision. A composite constraint declares which
        // column must be unique and which columns scope it.
        foreach ($config['unique'] ?? [] as $constraint) {
            $columns = $constraint['columns'];
            $field = $constraint['field'] ?? $columns[0];

            if (! in_array($field, $config['fields'], true)) {
                continue;
            }

            $rule = Rule::unique($config['table'], $columns[0]);
            foreach (array_slice($columns, 1) as $column) {
                $rule->where($column, $request->input($column));
            }

            $this->scopeUniqueToTenant($rule, $config['table']);

            $existing = $rules[$field] ?? [];
            $rules[$field] = array_merge(
                is_string($existing) ? explode('|', $existing) : Arr::wrap($existing),
                [$rule->ignore($request->route('id'), $config['id'] ?? 'id')],
            );
        }

        $data = $request->validate($rules);

        return array_intersect_key($data, array_flip($config['fields']));
    }

    /**
     * Convert `exists:table,column` rules on tenant tables into TenantExists so
     * foreign keys cannot reference another school's record. Platform tables
     * (users, roles, ...) keep the plain `exists:` rule.
     */
    private function scopeExistsRules(string|array $rule): string|array
    {
        if (is_array($rule)) {
            return array_map(fn ($r) => $this->scopeExistsRules($r), $rule);
        }

        $segments = explode('|', $rule);
        $out = [];
        foreach ($segments as $segment) {
            if (str_starts_with($segment, 'exists:')) {
                $parts = explode(',', substr($segment, 7), 2);
                $table = $parts[0];
                $column = $parts[1] ?? 'id';
                if (in_array($table, TenantTables::all(), true)) {
                    $out[] = new TenantExists($table, $column);

                    continue;
                }
            }
            $out[] = $segment;
        }

        return count($out) === 1 ? $out[0] : $out;
    }

    /**
     * Scope a Rule::unique to the active tenant when the table is tenant-scoped.
     * When no tenant is resolved the rule stays unscoped (stricter global
     * uniqueness), avoiding a fail-open.
     */
    private function scopeUniqueToTenant(Unique $rule, string $table): void
    {
        if (! in_array($table, TenantTables::all(), true)) {
            return;
        }

        $tenantId = app(TenantContext::class)->id();
        if ($tenantId !== null) {
            $rule->where('school_id', $tenantId);
        }
    }

    private function hasUniqueCode(string $table): bool
    {
        return in_array($table, ['levels', 'tracks', 'subjects', 'student_categories', 'fee_categories', 'discounts', 'penalty_rules', 'payment_methods', 'expense_categories', 'number_series'], true);
    }

    private function authorizeAction(string $permission): void
    {
        $user = request()->user();
        abort_unless($user && $user->can($permission), 403, 'You do not have permission to perform this action.');
    }
}
