<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only browser for the audit log, filterable by user, record type, event, date and a single record.
 */
class AuditLogController extends Controller
{
    /**
     * Events the logger writes, with their labels.
     */
    private const EVENTS = [
        'created' => 'Created',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'login' => 'Signed in',
        'logout' => 'Signed out',
        'login_failed' => 'Failed sign-in',
        'roles_changed' => 'Roles changed',
        'permissions_changed' => 'Permissions changed',
    ];

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:64'],
            'id' => ['nullable', 'integer'],
            'event' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $filters = [
            'search' => $validated['search'] ?? '',
            'user' => isset($validated['user']) ? (int) $validated['user'] : null,
            'type' => $validated['type'] ?? null,
            'id' => isset($validated['id']) ? (int) $validated['id'] : null,
            'event' => $validated['event'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($filters['search'], fn ($query, string $search) => $query->where('description', 'like', "%{$search}%"))
            ->when($filters['user'], fn ($query, int $user) => $query->where('user_id', $user))
            ->when($filters['type'], fn ($query, string $type) => $query->where('auditable_type', $type))
            ->when($filters['id'], fn ($query, int $id) => $query->where('auditable_id', $id))
            ->when($filters['event'], fn ($query, string $event) => $query->where('event', $event))
            ->when($filters['from'], fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'created_at' => $log->created_at->toIso8601String(),
                'user' => $log->user?->name,
                'event' => $log->event,
                'event_label' => self::EVENTS[$log->event] ?? Str::headline($log->event),
                'type' => $log->auditable_type,
                'type_label' => $log->auditable_type !== null ? Str::headline($log->auditable_type) : null,
                'auditable_id' => $log->auditable_id,
                'description' => $log->description,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
            ]);

        return Inertia::render('audit-log/index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'types' => AuditLog::query()->whereNotNull('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type')
                ->map(fn (string $type): array => ['value' => $type, 'label' => Str::headline($type)]),
            'events' => collect(self::EVENTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
        ]);
    }
}
