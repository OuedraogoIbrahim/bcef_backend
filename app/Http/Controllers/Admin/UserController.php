<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * UserController — Gestion des comptes utilisateurs (fournisseurs et clients)
 *
 * Les comptes fournisseurs sont créés par l'admin.
 * Les clients peuvent créer leur propre compte.
 */
class UserController extends Controller
{
    /**
     * Lister tous les utilisateurs avec filtres optionnels.
     *
     * GET /v1/admin/users
     * Paramètres : role (slug), is_active, search (nom, email, téléphone), per_page
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with(['roles', 'company'])
            ->withCount('listings');

        // Filtre par rôle (slug unique ou tableau de slugs via roles[])
        if ($request->filled('roles')) {
            $slugs = (array) $request->input('roles');
            $query->whereHas('roles', fn ($q) => $q->whereIn('slug', $slugs));
        } elseif ($request->filled('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('slug', $request->role));
        }

        // Filtre par statut actif/inactif
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        // Recherche par nom, email ou téléphone
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->latest()->paginate($request->per_page ?? 20);

        return response()->json($users);
    }

    /**
     * Créer un nouveau compte utilisateur (fournisseur ou client).
     *
     * POST /v1/admin/users
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['required', 'string', 'unique:users,phone'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => Hash::make($data['password']),
            'is_active' => true,
        ]);

        // Affecter le rôle initial
        $user->roles()->attach($data['role_id']);

        AuditLog::record(
            'user.created',
            "Compte utilisateur créé pour {$user->first_name} {$user->last_name} ({$user->email}).",
            $user
        );

        return response()->json([
            'message' => 'Compte utilisateur créé avec succès.',
            'data' => $user->load('roles'),
        ], 201);
    }

    /**
     * Détail d'un utilisateur avec ses rôles, profil entreprise et KYC.
     *
     * GET /v1/admin/users/{user}
     */
    public function show(User $user): JsonResponse
    {
        $user->load([
            'roles.permissions',
            'company',
            'latestIdentityDocument',
        ]);
        $user->loadCount('listings', 'payments');

        return response()->json(['data' => $user]);
    }

    /**
     * Modifier les informations d'un utilisateur.
     *
     * PUT /v1/admin/users/{user}
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'unique:users,email,' . $user->id],
            'phone' => ['sometimes', 'string', 'unique:users,phone,' . $user->id],
            'password' => ['sometimes', Password::min(8)->letters()->numbers()],
        ]);

        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $user->update($data);

        AuditLog::record(
            'user.updated',
            "Compte de {$user->first_name} {$user->last_name} modifié.",
            $user
        );

        return response()->json([
            'message' => 'Utilisateur modifié avec succès.',
            'data' => $user->fresh('roles', 'company'),
        ]);
    }

    /**
     * Activer ou désactiver un compte utilisateur.
     *
     * La désactivation prend effet à la requête suivante du compte visé
     * (middleware EnsureAccountIsActive), y compris s'il est déjà connecté.
     * Ses tokens restent en place : une réactivation rend donc sa session
     * immédiatement utilisable.
     *
     * PATCH /v1/admin/users/{user}/toggle-active
     */
    public function toggleActive(Request $request, User $user): JsonResponse
    {
        // Se désactiver soi-même reviendrait à se verrouiller hors du back-office
        // dès la requête suivante.
        if ($user->is_active && $request->user()->is($user)) {
            return response()->json([
                'message' => 'Vous ne pouvez pas désactiver votre propre compte.',
            ], 422);
        }

        $previousState = $user->is_active;
        $user->update(['is_active' => ! $previousState]);

        $action = $user->is_active ? 'activé' : 'désactivé';

        AuditLog::record(
            'user.toggled_active',
            "Compte de {$user->first_name} {$user->last_name} {$action}.",
            $user,
            ['is_active' => $previousState],
            ['is_active' => $user->is_active]
        );

        return response()->json([
            'message' => "Compte {$action} avec succès.",
            'data' => ['is_active' => $user->is_active],
        ]);
    }

    /**
     * Affecter un rôle à un utilisateur.
     *
     * POST /v1/admin/users/{user}/roles
     */
    public function assignRole(Request $request, User $user): JsonResponse
    {
        $request->validate([
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $role = Role::findOrFail($request->role_id);

        // syncWithoutDetaching pour ne pas supprimer les rôles existants
        $user->roles()->syncWithoutDetaching([$role->id]);

        AuditLog::record(
            'user.role_assigned',
            "Rôle '{$role->name}' affecté à {$user->first_name} {$user->last_name}.",
            $user
        );

        return response()->json([
            'message' => 'Rôle affecté avec succès.',
            'data' => $user->fresh('roles'),
        ]);
    }

    /**
     * Supprimer un utilisateur (soft delete).
     *
     * DELETE /v1/admin/users/{user}
     */
    public function destroy(User $user): JsonResponse
    {
        AuditLog::record(
            'user.deleted',
            "Compte de {$user->first_name} {$user->last_name} ({$user->email}) supprimé.",
            $user
        );

        $user->delete();

        return response()->json(['message' => 'Utilisateur supprimé avec succès.']);
    }
}
