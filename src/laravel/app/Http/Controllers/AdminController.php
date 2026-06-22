<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\Organization;
use App\Models\InvitationCode;
use App\Services\IncidentAuditService;
use App\Services\SystemHealthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class AdminController extends Controller
{

    // Панель администратора
    public function index()
    {
        $organizations = Organization::withCount('users')->get();
        $codes = InvitationCode::with('organization', 'creator')->latest()->take(20)->get();
        $staff = \App\Models\User::where('role', 'medical_staff')->with('organization')->get();
        $pendingIncidents = Schema::hasColumn('incidents', 'moderation_status')
            ? Incident::with(['creator:id,name', 'district:id,name'])
                ->where('moderation_status', Incident::MOD_PENDING)
                ->latest()
                ->take(30)
                ->get()
            : collect();

        return Inertia::render('Admin/Dashboard', [
            'organizations' => $organizations,
            'invitation_codes' => $codes,
            'staff' => $staff,
            'pending_incidents' => $pendingIncidents,
            'systemHealth' => SystemHealthService::summary(),
        ]);
    }

    // Создание организации
    public function storeOrganization(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|unique:organizations,code',
            'address' => 'nullable|string',
            'phone' => 'nullable|string',
        ]);

        Organization::create($request->all());

        return back()->with('success', 'Организация создана');
    }

    // Генерация пригласительного кода
    public function generateInvitation(Request $request)
    {
        $request->validate([
            'organization_id' => 'required|exists:organizations,id',
            'username' => 'required|string|unique:invitation_codes,username|unique:users,name',
            'expires_in_days' => 'nullable|integer|min:1|max:365',
        ]);

        $code = strtoupper(uniqid('MED-'));

        InvitationCode::create([
            'code' => $code,
            'username' => $request->username,
            'organization_id' => $request->organization_id,
            'created_by' => Auth::id(),
            'expires_at' => $request->expires_in_days ? now()->addDays($request->expires_in_days) : null,
        ]);

        return back()->with('success', "Код {$code} создан для пользователя {$request->username}");
    }

    // Удаление пользователя (медработника)
    public function deleteStaff($id)
    {
        $user = \App\Models\User::findOrFail($id);
        if ($user->role !== 'medical_staff') {
            abort(403);
        }
        $user->delete();
        return back()->with('success', 'Пользователь удален');
    }

    public function toggleBlockStaff($id)
    {
        if (! Schema::hasColumn('users', 'is_blocked')) {
            abort(503, 'Миграция блокировки не применена. Выполните: php artisan migrate');
        }

        $user = \App\Models\User::findOrFail($id);
        if ($user->role !== 'medical_staff') {
            abort(403);
        }

        $user->update(['is_blocked' => ! $user->is_blocked]);

        $message = $user->is_blocked
            ? "Аккаунт «{$user->name}» заблокирован"
            : "Аккаунт «{$user->name}» разблокирован";

        return back()->with('success', $message);
    }

    public function moderateIncident(Request $request, Incident $incident)
    {
        if (! Schema::hasColumn('incidents', 'moderation_status')) {
            abort(503, 'Миграция аудита не применена. Выполните: php artisan migrate');
        }

        $this->authorize('moderate', $incident);

        $validated = $request->validate([
            'action' => 'required|in:approve,reject',
            'note' => 'nullable|string|max:1000',
        ]);

        $before = IncidentAuditService::snapshot($incident);
        $status = $validated['action'] === 'approve'
            ? Incident::MOD_APPROVED
            : Incident::MOD_REJECTED;

        $incident->update([
            'moderation_status' => $status,
            'moderation_note' => $validated['note'] ?? null,
            'moderated_at' => now(),
            'moderated_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        IncidentAuditService::log(
            $incident,
            'moderated_'.$validated['action'],
            Auth::user(),
            $before,
            IncidentAuditService::snapshot($incident->fresh()),
            $request
        );

        $message = $status === Incident::MOD_APPROVED
            ? 'Инцидент одобрен и отображается на карте'
            : 'Инцидент отклонён';

        return back()->with('success', $message);
    }
}
