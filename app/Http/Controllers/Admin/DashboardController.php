<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IdentityDocument;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * DashboardController — Statistiques globales de la plateforme
 *
 * GET /v1/admin/dashboard
 */
class DashboardController extends Controller
{
    /**
     * Retourner les statistiques globales pour le tableau de bord Admin.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                // Utilisateurs
                'users' => [
                    'total' => User::count(),
                    'active' => User::where('is_active', true)->count(),
                    'inactive' => User::where('is_active', false)->count(),
                    'with_lifetime_access' => User::where('has_lifetime_access', true)->count(),
                ],

                // Annonces par statut
                'listings' => [
                    'total' => Listing::count(),
                    'pending_validation' => Listing::where('status', 'pending_validation')->count(),
                    'awaiting_payment' => Listing::where('status', 'awaiting_payment')->count(),
                    'published' => Listing::where('status', 'published')->count(),
                    'rejected' => Listing::where('status', 'rejected')->count(),
                    'archived' => Listing::where('status', 'archived')->count(),
                ],

                // KYC en attente de validation
                'kyc' => [
                    'pending' => IdentityDocument::where('status', 'pending')->count(),
                    'approved' => IdentityDocument::where('status', 'approved')->count(),
                    'rejected' => IdentityDocument::where('status', 'rejected')->count(),
                ],

                // Paiements
                'payments' => [
                    'total_completed' => Payment::where('status', 'completed')->count(),
                    'total_pending' => Payment::where('status', 'pending')->count(),
                    'revenue_total' => Payment::where('status', 'completed')->sum('amount'),
                    'revenue_month' => Payment::where('status', 'completed')
                        ->whereMonth('paid_at', now()->month)
                        ->whereYear('paid_at', now()->year)
                        ->sum('amount'),
                    'manual_payments' => Payment::where('is_manual', true)->where('status', 'completed')->count(),
                ],
            ],
        ]);
    }
}
