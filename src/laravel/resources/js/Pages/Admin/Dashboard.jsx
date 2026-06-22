import React, { useState } from 'react';
import { useForm, router } from '@inertiajs/react';

const STATUS_LABELS = {
    success: { text: 'OK', className: 'text-green-700 bg-green-100' },
    failed: { text: 'Ошибка', className: 'text-red-700 bg-red-100' },
    unknown: { text: 'Нет данных', className: 'text-gray-600 bg-gray-100' },
};

function formatDateTime(iso) {
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleString('ru-RU');
    } catch {
        return iso;
    }
}

export default function Dashboard({ organizations, invitation_codes, staff, pending_incidents = [], systemHealth = {} }) {
    const [showOrgForm, setShowOrgForm] = useState(false);
    const [showInviteForm, setShowInviteForm] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        code: '',
        address: '',
        phone: '',
    });

    const inviteForm = useForm({
        organization_id: '',
        username: '',
        expires_in_days: 30,
    });

    const createOrganization = (e) => {
        e.preventDefault();
        post('/admin/organizations');
    };

    const generateInvite = (e) => {
        e.preventDefault();
        inviteForm.post('/admin/invitations');
    };

    const deleteStaff = (id) => {
        if (confirm('Удалить этого сотрудника?')) {
            router.delete(`/admin/staff/${id}`);
        }
    };

    const moderateIncident = (incidentId, action) => {
        const note = action === 'reject'
            ? prompt('Причина отклонения (необязательно):') || ''
            : '';
        router.post(`/admin/incidents/${incidentId}/moderate`, { action, note }, { preserveScroll: true });
    };

    const toggleBlockStaff = (id, isBlocked) => {
        const action = isBlocked ? 'разблокировать' : 'заблокировать';
        if (confirm(`Вы уверены, что хотите ${action} этого сотрудника?`)) {
            router.post(`/admin/staff/${id}/toggle-block`, {}, { preserveScroll: true });
        }
    };

    return (
        <div className="p-6 max-w-7xl mx-auto">
            <h1 className="text-3xl font-bold mb-6">Панель администратора</h1>

            {/* Состояние системы */}
            <div className="bg-white shadow rounded-lg p-4 mb-6">
                <div className="flex justify-between items-center mb-4">
                    <h2 className="text-xl font-semibold">Состояние системы</h2>
                    <div className="flex items-center gap-3">
                        <span className={`px-3 py-1 rounded-full text-sm font-medium ${
                            systemHealth.healthy ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800'
                        }`}>
                            {systemHealth.healthy ? 'В норме' : 'Требует внимания'}
                        </span>
                        <a
                            href="/api/v1/health"
                            target="_blank"
                            rel="noreferrer"
                            className="text-sm text-blue-600 hover:underline"
                        >
                            /api/v1/health
                        </a>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                    {(systemHealth.tasks || []).map((task) => {
                        const status = STATUS_LABELS[task.status] || STATUS_LABELS.unknown;

                        return (
                            <div key={task.key} className="border rounded-lg p-3">
                                <div className="flex justify-between items-start gap-2 mb-1">
                                    <span className="font-medium">{task.label}</span>
                                    <span className={`text-xs px-2 py-0.5 rounded ${status.className}`}>
                                        {status.text}
                                    </span>
                                </div>
                                <p className="text-sm text-gray-600 mb-1">{task.message}</p>
                                {task.meta?.grid_points != null && (
                                    <p className="text-xs text-gray-500">
                                        Сетка: {task.meta.grid_points}/{task.meta.grid_points_configured ?? '?'}
                                        {task.meta.api_requests != null && (
                                            <> · API: {task.meta.api_requests}</>
                                        )}
                                    </p>
                                )}
                                {task.meta?.processed != null && task.meta?.total != null && (
                                    <p className="text-xs text-gray-500">
                                        Районов: {task.meta.processed}/{task.meta.total}
                                        {task.meta.errors > 0 && <> · ошибок: {task.meta.errors}</>}
                                    </p>
                                )}
                                <p className="text-xs text-gray-400">
                                    Последний запуск: {formatDateTime(task.last_run)}
                                </p>
                            </div>
                        );
                    })}
                </div>

                {systemHealth.checked_at && (
                    <p className="text-xs text-gray-400 mt-3">
                        Проверено: {formatDateTime(systemHealth.checked_at)}
                    </p>
                )}
            </div>

            {/* Организации */}
            <div className="bg-white shadow rounded-lg p-4 mb-6">
                <div className="flex justify-between items-center mb-4">
                    <h2 className="text-xl font-semibold">Организации</h2>
                    <button
                        onClick={() => setShowOrgForm(!showOrgForm)}
                        className="bg-green-600 text-white px-4 py-2 rounded"
                    >
                        + Добавить
                    </button>
                </div>

                {showOrgForm && (
                    <form onSubmit={createOrganization} className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4 p-4 border rounded">
                        <input
                            type="text"
                            placeholder="Название"
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            className="border rounded px-3 py-2"
                            required
                        />
                        <input
                            type="text"
                            placeholder="Код (например MOS-CLINIC-001)"
                            value={data.code}
                            onChange={e => setData('code', e.target.value)}
                            className="border rounded px-3 py-2"
                            required
                        />
                        <input
                            type="text"
                            placeholder="Адрес"
                            value={data.address}
                            onChange={e => setData('address', e.target.value)}
                            className="border rounded px-3 py-2"
                        />
                        <input
                            type="text"
                            placeholder="Телефон"
                            value={data.phone}
                            onChange={e => setData('phone', e.target.value)}
                            className="border rounded px-3 py-2"
                        />
                        <button type="submit" disabled={processing} className="bg-blue-600 text-white px-4 py-2 rounded col-span-2">
                            Создать
                        </button>
                    </form>
                )}

                <ul className="divide-y">
                    {organizations.map(org => (
                        <li key={org.id} className="py-2 flex justify-between">
                            <span>{org.name} ({org.code}) - сотрудников: {org.users_count}</span>
                        </li>
                    ))}
                </ul>
            </div>

            {/* Коды приглашения */}
            <div className="bg-white shadow rounded-lg p-4 mb-6">
                <div className="flex justify-between items-center mb-4">
                    <h2 className="text-xl font-semibold">Пригласительные коды</h2>
                    <button
                        onClick={() => setShowInviteForm(!showInviteForm)}
                        className="bg-purple-600 text-white px-4 py-2 rounded"
                    >
                        + Сгенерировать
                    </button>
                </div>

                {showInviteForm && (
                    <form onSubmit={generateInvite} className="flex flex-wrap gap-4 mb-4 p-4 border rounded">
                        <select
                            value={inviteForm.data.organization_id}
                            onChange={e => inviteForm.setData('organization_id', e.target.value)}
                            className="border rounded px-3 py-2 flex-1 min-w-[200px]"
                            required
                        >
                            <option value="">Выберите организацию</option>
                            {organizations.map(org => (
                                <option key={org.id} value={org.id}>{org.name}</option>
                            ))}
                        </select>
                        <input
                            type="text"
                            placeholder="Имя пользователя"
                            value={inviteForm.data.username}
                            onChange={e => inviteForm.setData('username', e.target.value)}
                            className="border rounded px-3 py-2 flex-1 min-w-[200px]"
                            required
                        />
                        <input
                            type="number"
                            placeholder="Срок (дней)"
                            value={inviteForm.data.expires_in_days}
                            onChange={e => inviteForm.setData('expires_in_days', e.target.value)}
                            className="border rounded px-3 py-2 w-32"
                        />
                        <button type="submit" disabled={inviteForm.processing} className="bg-purple-600 text-white px-4 py-2 rounded">
                            Создать код
                        </button>
                    </form>
                )}

                <ul className="divide-y">
                    {invitation_codes.map(code => (
                        <li key={code.id} className="py-2 flex justify-between text-sm">
                            <span><strong>{code.code}</strong> — {code.organization.name}</span>
                            <span className={code.used ? 'text-red-500' : 'text-green-600'}>
                                {code.used ? 'Использован' : 'Активен'} {code.expires_at && `(до ${code.expires_at})`}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>

            {/* Модерация инцидентов */}
            <div className="bg-white shadow rounded-lg p-4 mb-6">
                <h2 className="text-xl font-semibold mb-4">
                    Модерация инцидентов
                    {pending_incidents.length > 0 && (
                        <span className="ml-2 text-sm font-normal text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full">
                            {pending_incidents.length} на проверке
                        </span>
                    )}
                </h2>
                {pending_incidents.length === 0 ? (
                    <p className="text-gray-500 text-sm">Нет инцидентов, ожидающих модерации.</p>
                ) : (
                    <ul className="divide-y">
                        {pending_incidents.map((incident) => (
                            <li key={incident.id} className="py-3 flex flex-col sm:flex-row sm:justify-between sm:items-start gap-3">
                                <div className="text-sm">
                                    <div className="font-medium">{incident.title || incident.anamnesis?.slice(0, 80) || `Инцидент #${incident.id}`}</div>
                                    <div className="text-gray-600 mt-1">
                                        {incident.creator?.name && <>Автор: {incident.creator.name} · </>}
                                        {incident.district?.name && <>Район: {incident.district.name} · </>}
                                        {incident.created_at && formatDateTime(incident.created_at)}
                                    </div>
                                    {incident.address && (
                                        <div className="text-gray-500 mt-1">📍 {incident.address}</div>
                                    )}
                                </div>
                                <div className="flex gap-2 shrink-0">
                                    <button
                                        type="button"
                                        onClick={() => moderateIncident(incident.id, 'approve')}
                                        className="bg-green-600 text-white px-3 py-1.5 rounded text-sm hover:bg-green-700"
                                    >
                                        Одобрить
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => moderateIncident(incident.id, 'reject')}
                                        className="bg-red-600 text-white px-3 py-1.5 rounded text-sm hover:bg-red-700"
                                    >
                                        Отклонить
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {/* Сотрудники */}
            <div className="bg-white shadow rounded-lg p-4">
                <h2 className="text-xl font-semibold mb-4">Медицинские сотрудники</h2>
                <ul className="divide-y">
                    {staff.map(user => (
                        <li key={user.id} className="py-2 flex justify-between items-center gap-3">
                            <span>
                                {user.name} — {user.organization?.name || 'Без организации'}
                                {user.is_blocked && (
                                    <span className="ml-2 text-xs text-red-600 font-medium">заблокирован</span>
                                )}
                            </span>
                            <div className="flex gap-3 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => toggleBlockStaff(user.id, user.is_blocked)}
                                    className={user.is_blocked ? 'text-green-700 hover:text-green-900 text-sm' : 'text-amber-700 hover:text-amber-900 text-sm'}
                                >
                                    {user.is_blocked ? 'Разблокировать' : 'Заблокировать'}
                                </button>
                                <button
                                    onClick={() => deleteStaff(user.id)}
                                    className="text-red-600 hover:text-red-800 text-sm"
                                >
                                    Удалить
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
}