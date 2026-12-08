<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    // ── Helpers ────────────────────────────────────────────────────────────

    /** Serialize a user with their Spatie roles for API responses. */
    private function serializeUser(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'phone'      => $user->phone,
            'avatar'     => $user->avatar,
            'is_active'  => $user->is_active,
            'roles'      => $user->getRoleNames(),        // Spatie roles array
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];
    }

    /** Validate that at least one super_admin will still exist after a change. */
    private function guardLastSuperAdmin(User $target, ?array $newRoles = null): bool
    {
        $isSuperAdmin = $target->hasRole('super_admin');

        if (!$isSuperAdmin) {
            return false; // not a super_admin — no guard needed
        }

        // If new roles still include super_admin, all good
        if ($newRoles !== null && in_array('super_admin', $newRoles, true)) {
            return false;
        }

        // Count remaining active super_admins
        $remaining = User::role('super_admin')->where('is_active', true)->count();
        return $remaining <= 1; // true = this IS the last one
    }

    // ── Endpoints ──────────────────────────────────────────────────────────

    /**
     * List all users with their Spatie roles.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with('roles')->latest();

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter by Spatie role name
        if ($role = $request->get('role')) {
            $query->role($role);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', (bool) $request->get('is_active'));
        }

        $users = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'data'    => $users->map(fn ($u) => $this->serializeUser($u)),
            'meta'    => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'total'        => $users->total(),
            ],
        ]);
    }

    /**
     * Show single user with roles.
     */
    public function show(int $id): JsonResponse
    {
        $user = User::with('roles')->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->serializeUser($user)]);
    }

    /**
     * Create a new user and assign Spatie roles.
     */
    public function store(Request $request): JsonResponse
    {
        $validRoles = Role::pluck('name')->toArray();

        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|unique:users,email',
            'password'  => 'required|string|min:8',
            'roles'     => ['required', 'array'],
            'roles.*'   => ['string', Rule::in($validRoles)],
            'phone'     => 'nullable|string|max:30',
            'avatar'    => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        // Only super_admin can assign super_admin role
        if (in_array('super_admin', $validated['roles'], true)) {
            $this->authorize('assign-super-admin'); // Gate::before will allow it for super_admin
        }

        $user = User::create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'password'  => Hash::make($validated['password']),
            'phone'     => $validated['phone'] ?? null,
            'avatar'    => $validated['avatar'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $user->syncRoles($validated['roles']);

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
            'data'    => $this->serializeUser($user),
        ], 201);
    }

    /**
     * Update user profile (without touching roles — use assignRoles for that).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name'      => 'sometimes|string|max:255',
            'email'     => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password'  => 'nullable|string|min:8',
            'phone'     => 'nullable|string|max:30',
            'avatar'    => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        $passwordChanged = false;

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
            $passwordChanged = true;
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        // Security: revoke all tokens when password changes
        if ($passwordChanged) {
            $user->revokeAllTokens();
        }

        return response()->json([
            'success' => true,
            'message' => 'User updated.' . ($passwordChanged ? ' All sessions revoked due to password change.' : ''),
            'data'    => $this->serializeUser($user->fresh('roles')),
        ]);
    }

    /**
     * Assign (sync) Spatie roles to a user.
     * Only users with 'users.assign-roles' permission can call this.
     * Protects the last super_admin from having their role removed.
     */
    public function assignRoles(Request $request, int $id): JsonResponse
    {
        $validRoles = Role::pluck('name')->toArray();

        $validated = $request->validate([
            'roles'   => ['required', 'array'],
            'roles.*' => ['string', Rule::in($validRoles)],
        ]);

        $user = User::with('roles')->findOrFail($id);

        // Guard: cannot remove super_admin role if this is the last one
        if ($this->guardLastSuperAdmin($user, $validated['roles'])) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot remove super_admin role: at least one active super_admin must remain.',
            ], 422);
        }

        // Guard: cannot assign super_admin unless the caller IS super_admin
        if (in_array('super_admin', $validated['roles'], true) && !$request->user()->hasRole('super_admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Only a super_admin can assign the super_admin role.',
            ], 403);
        }

        $oldRoles   = $user->getRoleNames()->toArray();
        $rolesChanged = array_diff($validated['roles'], $oldRoles) || array_diff($oldRoles, $validated['roles']);

        $user->syncRoles($validated['roles']);

        // Security: revoke all tokens when roles change (force re-login with new permissions)
        if ($rolesChanged) {
            $user->revokeAllTokens();
        }

        return response()->json([
            'success' => true,
            'message' => 'Roles updated.' . ($rolesChanged ? ' All user sessions revoked.' : ''),
            'data'    => $this->serializeUser($user->fresh('roles')),
        ]);
    }

    /**
     * Toggle user active status.
     * Deactivating revokes all tokens immediately.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        // Prevent deactivating yourself
        if ($user->id === auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot deactivate your own account.',
            ], 422);
        }

        // Protect last active super_admin
        if (!$user->is_active === false && $this->guardLastSuperAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot deactivate the last active super_admin.',
            ], 422);
        }

        $user->update(['is_active' => !$user->is_active]);

        // If deactivating, immediately revoke all their tokens
        if (!$user->is_active) {
            $user->revokeAllTokens();
        }

        return response()->json([
            'success' => true,
            'message' => $user->is_active ? 'User activated.' : 'User deactivated and all sessions revoked.',
            'data'    => $this->serializeUser($user->fresh('roles')),
        ]);
    }

    /**
     * Delete user.
     * Cannot delete yourself or the last super_admin.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        if ($this->guardLastSuperAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete the last active super_admin.',
            ], 422);
        }

        // Revoke all tokens before deleting
        $user->revokeAllTokens();
        $user->delete();

        return response()->json(['success' => true, 'message' => 'User deleted.']);
    }
}
