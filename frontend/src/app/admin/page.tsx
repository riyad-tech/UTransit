'use client';

import React, { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import {
  Bus,
  Route as RouteIcon,
  MapPin,
  CalendarClock,
  Users,
  Activity,
  ShieldAlert,
  Plus,
  Trash2,
  CheckCircle2,
  Ban,
  RefreshCw,
  Upload,
  AlertTriangle,
} from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { apiRequest, ApiError } from '@/lib/api';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Skeleton, EmptyState } from '@/components/ui/Feedback';
import type { BusItem, RouteItem, Stop, ScheduleItem, LiveBusPosition } from '@/types/utransit';

type AdminTab = 'overview' | 'buses' | 'routes' | 'stops' | 'schedules' | 'import' | 'gps' | 'users';

interface DataHealthPayload {
  demo_mode_enabled: boolean;
  counts: {
    real: { buses: number; routes: number; stops: number; schedules: number };
    demo: { buses: number; routes: number; stops: number; schedules: number };
  };
  warnings: {
    routes_missing_schedules: { id: number; code: string; name: string; is_demo: boolean }[];
    routes_missing_stops: { id: number; code: string; name: string; is_demo: boolean }[];
    buses_without_routes: { id: number; bus_number: string; is_demo: boolean }[];
  };
}

interface CsvImportResult {
  entity: string;
  dry_run: boolean;
  imported_count: number;
  errors: string[];
  warnings: string[];
}

interface OverviewKpis {
  total_users: number;
  active_users_24h: number;
  total_buses: number;
  live_buses: number;
  estimated_buses: number;
  offline_buses: number;
  active_routes: number;
  active_gps_contributors: number;
  active_trips: number;
  average_delay_minutes: number;
  gps_health_percent: number;
  suspicious_reports_6h: number;
}

interface AdminUserRow {
  id: number;
  name: string;
  email: string;
  status: 'active' | 'suspended' | 'pending';
  is_verified: boolean;
  roles: { name: string; display_name: string }[];
}

export default function AdminDashboardPage() {
  const { user, loading: authLoading } = useAuth();
  const { pushToast } = useToast();
  const [tab, setTab] = useState<AdminTab>('overview');
  const [loading, setLoading] = useState(true);

  const [kpis, setKpis] = useState<OverviewKpis | null>(null);
  const [buses, setBuses] = useState<BusItem[]>([]);
  const [routes, setRoutes] = useState<RouteItem[]>([]);
  const [stops, setStops] = useState<Stop[]>([]);
  const [schedules, setSchedules] = useState<ScheduleItem[]>([]);
  const [users, setUsers] = useState<AdminUserRow[]>([]);
  const [gpsPositions, setGpsPositions] = useState<(LiveBusPosition & { bus?: BusItem; route?: RouteItem })[]>([]);
  const [dataHealth, setDataHealth] = useState<DataHealthPayload | null>(null);
  const [importEntity, setImportEntity] = useState<'stops' | 'routes' | 'route_stops' | 'buses' | 'schedules'>('buses');
  const [csvText, setCsvText] = useState('');
  const [importResult, setImportResult] = useState<CsvImportResult | null>(null);

  // Forms
  const [busForm, setBusForm] = useState({
    bus_number: '',
    registration_number: '',
    name: '',
    bus_type: 'standard',
    capacity: 45,
    route_id: '',
  });

  const [routeForm, setRouteForm] = useState({
    code: '',
    name: '',
    origin_name: '',
    destination_name: '',
    color_hex: '#2563EB',
    distance_km: 12,
    estimated_duration_min: 40,
  });

  const [stopForm, setStopForm] = useState({
    code: '',
    name: '',
    landmark: '',
    latitude: '23.876895',
    longitude: '90.320159',
    is_campus_stop: false,
  });

  const [scheduleForm, setScheduleForm] = useState({
    route_id: '',
    bus_id: '',
    direction: 'outbound',
    departure_time: '08:00',
    arrival_time: '08:45',
  });

  const loadAll = useCallback(async () => {
    if (!user?.is_admin) return;
    setLoading(true);
    try {
      const [ov, b, r, s, sc, u, gps, dh] = await Promise.all([
        apiRequest<{ kpis: OverviewKpis }>('/admin/dashboard'),
        apiRequest<BusItem[]>('/buses'),
        apiRequest<RouteItem[]>('/routes'),
        apiRequest<Stop[]>('/stops'),
        apiRequest<ScheduleItem[]>('/schedules'),
        apiRequest<{ users: AdminUserRow[] }>('/admin/users'),
        apiRequest<{ bus_positions: (LiveBusPosition & { bus?: BusItem; route?: RouteItem })[] }>('/admin/gps-monitoring'),
        apiRequest<DataHealthPayload>('/admin/data-health'),
      ]);
      setKpis(ov.data.kpis);
      setBuses(b.data);
      setRoutes(r.data);
      setStops(s.data);
      setSchedules(sc.data);
      setUsers(u.data.users);
      setGpsPositions(gps.data.bus_positions);
      setDataHealth(dh.data);
    } catch (err) {
      pushToast({
        kind: 'error',
        title: 'Failed to load admin data',
        description: err instanceof Error ? err.message : 'Check API connectivity',
      });
    } finally {
      setLoading(false);
    }
  }, [user?.is_admin, pushToast]);

  useEffect(() => {
    if (!authLoading && user?.is_admin) {
      loadAll();
    } else if (!authLoading) {
      setLoading(false);
    }
  }, [authLoading, user?.is_admin, loadAll]);

  const handleCreateBus = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/admin/buses', {
        method: 'POST',
        body: JSON.stringify({
          bus_number: busForm.bus_number,
          registration_number: busForm.registration_number,
          name: busForm.name || null,
          bus_type: busForm.bus_type,
          capacity: Number(busForm.capacity),
          route_ids: busForm.route_id ? [Number(busForm.route_id)] : [],
        }),
      });
      pushToast({ kind: 'success', title: `Bus ${busForm.bus_number} created` });
      setBusForm({ bus_number: '', registration_number: '', name: '', bus_type: 'standard', capacity: 45, route_id: '' });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to create bus' });
    }
  };

  const handleDeleteBus = async (id: number) => {
    if (!window.confirm('Are you sure you want to delete this bus? This action is logged in the audit trail.')) {
      return;
    }
    try {
      await apiRequest(`/admin/buses/${id}`, { method: 'DELETE' });
      pushToast({ kind: 'success', title: 'Bus removed' });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Delete failed' });
    }
  };

  const handleCsvImport = async (dryRun: boolean) => {
    if (!csvText.trim()) {
      pushToast({ kind: 'error', title: 'Paste CSV content first' });
      return;
    }
    try {
      const res = await apiRequest<CsvImportResult>(`/admin/import/${importEntity}`, {
        method: 'POST',
        body: JSON.stringify({ csv: csvText, dry_run: dryRun }),
      });
      setImportResult(res.data);
      pushToast({
        kind: res.data.errors.length > 0 ? 'info' : 'success',
        title: dryRun
          ? `Dry-run validated ${res.data.imported_count} row(s)`
          : `Imported ${res.data.imported_count} REAL ${importEntity} record(s)`,
      });
      if (!dryRun) loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'CSV import failed' });
    }
  };

  const handlePurgeDemoData = async () => {
    if (!window.confirm('Permanently delete ALL [DEMO] buses, routes, stops, schedules, and announcements? Real DIU data will be preserved.')) {
      return;
    }
    try {
      await apiRequest('/admin/demo-data', {
        method: 'DELETE',
        body: JSON.stringify({ confirm: true }),
      });
      pushToast({ kind: 'success', title: 'All demo transport records purged' });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Purge failed' });
    }
  };

  const handleCreateRoute = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/admin/routes', {
        method: 'POST',
        body: JSON.stringify({
          ...routeForm,
          distance_km: Number(routeForm.distance_km),
          estimated_duration_min: Number(routeForm.estimated_duration_min),
        }),
      });
      pushToast({ kind: 'success', title: `Route ${routeForm.code} created` });
      setRouteForm({ code: '', name: '', origin_name: '', destination_name: '', color_hex: '#2563EB', distance_km: 12, estimated_duration_min: 40 });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to create route' });
    }
  };

  const handleCreateStop = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/admin/stops', {
        method: 'POST',
        body: JSON.stringify({
          ...stopForm,
          latitude: Number(stopForm.latitude),
          longitude: Number(stopForm.longitude),
        }),
      });
      pushToast({ kind: 'success', title: `Stop ${stopForm.name} created` });
      setStopForm({ code: '', name: '', landmark: '', latitude: '23.876895', longitude: '90.320159', is_campus_stop: false });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to create stop' });
    }
  };

  const handleCreateSchedule = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/admin/schedules', {
        method: 'POST',
        body: JSON.stringify({
          route_id: Number(scheduleForm.route_id),
          bus_id: scheduleForm.bus_id ? Number(scheduleForm.bus_id) : null,
          direction: scheduleForm.direction,
          departure_time: scheduleForm.departure_time,
          arrival_time: scheduleForm.arrival_time || null,
        }),
      });
      pushToast({ kind: 'success', title: 'Schedule added' });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to create schedule' });
    }
  };

  const handleToggleUserStatus = async (u: AdminUserRow) => {
    const nextStatus = u.status === 'suspended' ? 'active' : 'suspended';
    try {
      await apiRequest(`/admin/users/${u.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: nextStatus }),
      });
      pushToast({ kind: 'success', title: `User ${u.name} marked ${nextStatus}` });
      loadAll();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to update user' });
    }
  };

  if (authLoading || loading) {
    return (
      <div className="mx-auto max-w-7xl px-4 py-8 space-y-6">
        <Skeleton className="h-10 w-64" />
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <Skeleton className="h-28" />
          <Skeleton className="h-28" />
          <Skeleton className="h-28" />
          <Skeleton className="h-28" />
        </div>
      </div>
    );
  }

  if (!user?.is_admin) {
    return (
      <div className="mx-auto max-w-xl px-4 py-16">
        <EmptyState
          icon={<ShieldAlert className="h-6 w-6 text-rose-500" />}
          title="Administrator Access Required"
          description="Sign in with a Transport Administrator or Super Administrator account to manage DIU fleet, routes, schedules, and GPS monitoring."
          action={
            <Link
              href="/login"
              className="inline-flex rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            >
              Sign in as Admin
            </Link>
          }
        />
      </div>
    );
  }

  const tabs: { id: AdminTab; label: string; icon: React.ElementType }[] = [
    { id: 'overview', label: 'Overview', icon: Activity },
    { id: 'buses', label: `Buses (${buses.length})`, icon: Bus },
    { id: 'routes', label: `Routes (${routes.length})`, icon: RouteIcon },
    { id: 'stops', label: `Stops (${stops.length})`, icon: MapPin },
    { id: 'schedules', label: `Schedules (${schedules.length})`, icon: CalendarClock },
    { id: 'import', label: 'CSV Import & Data Health', icon: Upload },
    { id: 'gps', label: 'GPS Monitor', icon: ShieldAlert },
    { id: 'users', label: `Users (${users.length})`, icon: Users },
  ];

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
            Transport Administration
          </h1>
          <p className="text-sm text-slate-500 dark:text-slate-400">
            Manage DIU fleet, routes, stops, schedules, users, and passenger GPS verification health.
          </p>
        </div>
        <button
          onClick={loadAll}
          className="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#0F1E33] px-3.5 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800"
        >
          <RefreshCw className="h-4 w-4" />
          Refresh
        </button>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-1.5 border-b border-slate-200 dark:border-slate-800 pb-3">
        {tabs.map((t) => {
          const Icon = t.icon;
          const active = tab === t.id;
          return (
            <button
              key={t.id}
              onClick={() => setTab(t.id)}
              className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-medium transition-colors ${
                active
                  ? 'bg-[#102A43] dark:bg-blue-600 text-white'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
              }`}
            >
              <Icon className="h-4 w-4" />
              {t.label}
            </button>
          );
        })}
      </div>

      {/* OVERVIEW */}
      {tab === 'overview' && kpis && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {[
            { label: 'Live GPS Buses', value: kpis.live_buses, sub: `${kpis.estimated_buses} estimated • ${kpis.offline_buses} offline` },
            { label: 'Active GPS Contributors', value: kpis.active_gps_contributors, sub: `${kpis.active_trips} active trips` },
            { label: 'GPS System Health', value: `${kpis.gps_health_percent}%`, sub: `${kpis.suspicious_reports_6h} flagged (6h)` },
            { label: 'Registered Users', value: kpis.total_users, sub: `${kpis.active_users_24h} active in 24h` },
            { label: 'Total Fleet Buses', value: kpis.total_buses, sub: `${kpis.active_routes} active routes` },
            { label: 'Average Delay', value: `${kpis.average_delay_minutes} min`, sub: 'Across tracked buses' },
          ].map((card) => (
            <div
              key={card.label}
              className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 shadow-xs"
            >
              <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                {card.label}
              </p>
              <p className="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{card.value}</p>
              <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{card.sub}</p>
            </div>
          ))}
        </div>
      )}

      {/* BUSES */}
      {tab === 'buses' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form
            onSubmit={handleCreateBus}
            className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit"
          >
            <h2 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
              <Plus className="h-4 w-4 text-blue-600" /> Add Bus
            </h2>
            <input
              required
              placeholder="Bus Number (e.g. DIU-12)"
              value={busForm.bus_number}
              onChange={(e) => setBusForm({ ...busForm, bus_number: e.target.value })}
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
            />
            <input
              required
              placeholder="Registration Number"
              value={busForm.registration_number}
              onChange={(e) => setBusForm({ ...busForm, registration_number: e.target.value })}
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
            />
            <input
              placeholder="Bus Name (optional)"
              value={busForm.name}
              onChange={(e) => setBusForm({ ...busForm, name: e.target.value })}
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
            />
            <div className="grid grid-cols-2 gap-2">
              <select
                value={busForm.bus_type}
                onChange={(e) => setBusForm({ ...busForm, bus_type: e.target.value })}
                className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
              >
                <option value="standard">Standard</option>
                <option value="ac">AC Bus</option>
                <option value="shuttle">Shuttle</option>
                <option value="minibus">Minibus</option>
              </select>
              <input
                type="number"
                min={10}
                max={120}
                value={busForm.capacity}
                onChange={(e) => setBusForm({ ...busForm, capacity: Number(e.target.value) })}
                className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
              />
            </div>
            <select
              value={busForm.route_id}
              onChange={(e) => setBusForm({ ...busForm, route_id: e.target.value })}
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm"
            >
              <option value="">Assign Primary Route (optional)</option>
              {routes.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.code} — {r.name}
                </option>
              ))}
            </select>
            <button
              type="submit"
              className="w-full rounded-xl bg-[#2563EB] py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
            >
              Save Bus
            </button>
          </form>

          <div className="lg:col-span-2 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 dark:bg-[#0B192C] text-xs uppercase text-slate-500">
                  <tr>
                    <th className="px-4 py-3">Bus</th>
                    <th className="px-4 py-3">Registration</th>
                    <th className="px-4 py-3">Capacity</th>
                    <th className="px-4 py-3">Tracking</th>
                    <th className="px-4 py-3 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                  {buses.map((b) => (
                    <tr key={b.id}>
                      <td className="px-4 py-3 font-semibold text-slate-900 dark:text-white">
                        <span className="inline-flex items-center gap-1.5">
                          {b.bus_number}
                          <span className={`rounded px-1.5 py-0.5 text-[10px] font-bold uppercase ${b.is_demo ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'}`}>
                            {b.is_demo ? 'DEMO' : 'REAL'}
                          </span>
                        </span>
                        {b.name && <span className="block text-xs font-normal text-slate-500">{b.name}</span>}
                      </td>
                      <td className="px-4 py-3 text-slate-600 dark:text-slate-300">{b.registration_number}</td>
                      <td className="px-4 py-3 text-slate-600 dark:text-slate-300">{b.capacity} seats</td>
                      <td className="px-4 py-3">
                        <StatusBadge status={b.live_position?.tracking_status || 'offline'} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <button
                          onClick={() => handleDeleteBus(b.id)}
                          className="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40"
                          title="Delete bus"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* ROUTES */}
      {tab === 'routes' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form
            onSubmit={handleCreateRoute}
            className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit"
          >
            <h2 className="text-base font-bold text-slate-900 dark:text-white">Add Route</h2>
            <input required placeholder="Route Code (e.g. R-04)" value={routeForm.code} onChange={(e) => setRouteForm({ ...routeForm, code: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input required placeholder="Route Name" value={routeForm.name} onChange={(e) => setRouteForm({ ...routeForm, name: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input required placeholder="Origin Name" value={routeForm.origin_name} onChange={(e) => setRouteForm({ ...routeForm, origin_name: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input required placeholder="Destination Name" value={routeForm.destination_name} onChange={(e) => setRouteForm({ ...routeForm, destination_name: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <div className="grid grid-cols-3 gap-2">
              <input type="color" value={routeForm.color_hex} onChange={(e) => setRouteForm({ ...routeForm, color_hex: e.target.value })} className="h-10 w-full rounded-xl border border-slate-300 dark:border-slate-700" />
              <input type="number" step="0.1" placeholder="km" value={routeForm.distance_km} onChange={(e) => setRouteForm({ ...routeForm, distance_km: Number(e.target.value) })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
              <input type="number" placeholder="min" value={routeForm.estimated_duration_min} onChange={(e) => setRouteForm({ ...routeForm, estimated_duration_min: Number(e.target.value) })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            </div>
            <button type="submit" className="w-full rounded-xl bg-[#2563EB] py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
              Save Route
            </button>
          </form>

          <div className="lg:col-span-2 space-y-3">
            {routes.map((r) => (
              <div key={r.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 flex items-center justify-between">
                <div className="flex items-center gap-3">
                  <span className="h-4 w-4 rounded-full shrink-0" style={{ backgroundColor: r.color_hex }} />
                  <div>
                    <p className="font-semibold text-slate-900 dark:text-white">
                      {r.code} — {r.name}
                    </p>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                      {r.origin_name} → {r.destination_name} • {r.distance_km} km • ~{r.estimated_duration_min} min
                    </p>
                  </div>
                </div>
                <span className="rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-1 text-xs font-medium">
                  {r.stops?.length || 0} stops
                </span>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* STOPS */}
      {tab === 'stops' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form onSubmit={handleCreateStop} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit">
            <h2 className="text-base font-bold text-slate-900 dark:text-white">Add Stop</h2>
            <input required placeholder="Stop Code (e.g. SAV-01)" value={stopForm.code} onChange={(e) => setStopForm({ ...stopForm, code: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input required placeholder="Stop Name" value={stopForm.name} onChange={(e) => setStopForm({ ...stopForm, name: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input placeholder="Landmark" value={stopForm.landmark} onChange={(e) => setStopForm({ ...stopForm, landmark: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <div className="grid grid-cols-2 gap-2">
              <input required placeholder="Latitude" value={stopForm.latitude} onChange={(e) => setStopForm({ ...stopForm, latitude: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
              <input required placeholder="Longitude" value={stopForm.longitude} onChange={(e) => setStopForm({ ...stopForm, longitude: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            </div>
            <button type="submit" className="w-full rounded-xl bg-[#2563EB] py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
              Save Stop
            </button>
          </form>

          <div className="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
            {stops.map((s) => (
              <div key={s.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4">
                <p className="font-semibold text-slate-900 dark:text-white">{s.name}</p>
                <p className="text-xs text-slate-500">{s.code} • {s.landmark || 'No landmark'}</p>
                <p className="mt-1 font-mono text-xs text-slate-400">
                  {s.latitude.toFixed(5)}, {s.longitude.toFixed(5)}
                </p>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* SCHEDULES */}
      {tab === 'schedules' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form onSubmit={handleCreateSchedule} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit">
            <h2 className="text-base font-bold text-slate-900 dark:text-white">Add Schedule</h2>
            <select required value={scheduleForm.route_id} onChange={(e) => setScheduleForm({ ...scheduleForm, route_id: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
              <option value="">Select Route</option>
              {routes.map((r) => <option key={r.id} value={r.id}>{r.code} — {r.name}</option>)}
            </select>
            <select value={scheduleForm.bus_id} onChange={(e) => setScheduleForm({ ...scheduleForm, bus_id: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
              <option value="">Assigned Bus (optional)</option>
              {buses.map((b) => <option key={b.id} value={b.id}>{b.bus_number}</option>)}
            </select>
            <select value={scheduleForm.direction} onChange={(e) => setScheduleForm({ ...scheduleForm, direction: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
              <option value="outbound">Outbound (To Campus)</option>
              <option value="return">Return (From Campus)</option>
            </select>
            <div className="grid grid-cols-2 gap-2">
              <input type="time" required value={scheduleForm.departure_time} onChange={(e) => setScheduleForm({ ...scheduleForm, departure_time: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
              <input type="time" value={scheduleForm.arrival_time} onChange={(e) => setScheduleForm({ ...scheduleForm, arrival_time: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            </div>
            <button type="submit" className="w-full rounded-xl bg-[#2563EB] py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
              Save Schedule
            </button>
          </form>

          <div className="lg:col-span-2 space-y-2.5">
            {schedules.map((sc) => (
              <div key={sc.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 flex items-center justify-between">
                <div>
                  <p className="font-semibold text-slate-900 dark:text-white">
                    {sc.route?.name || `Route #${sc.route_id}`}
                  </p>
                  <p className="text-xs text-slate-500">
                    {sc.direction.toUpperCase()} • Departs {sc.departure_time} {sc.bus ? `• ${sc.bus.bus_number}` : ''}
                  </p>
                </div>
                <span className="rounded-full bg-blue-50 dark:bg-blue-950/60 px-3 py-1 text-xs font-semibold text-blue-700 dark:text-blue-300">
                  {sc.departure_time.slice(0, 5)}
                </span>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* CSV IMPORT & DATA HEALTH */}
      {tab === 'import' && (
        <div className="space-y-6">
          {dataHealth && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="rounded-2xl border border-emerald-200 dark:border-emerald-900 bg-white dark:bg-[#0F1E33] p-5">
                <p className="text-xs font-bold uppercase text-emerald-700 dark:text-emerald-400">REAL DIU Records</p>
                <p className="mt-2 text-sm text-slate-700 dark:text-slate-200">
                  {dataHealth.counts.real.buses} buses • {dataHealth.counts.real.routes} routes • {dataHealth.counts.real.stops} stops • {dataHealth.counts.real.schedules} schedules
                </p>
              </div>
              <div className="rounded-2xl border border-amber-200 dark:border-amber-900 bg-white dark:bg-[#0F1E33] p-5 flex items-center justify-between gap-3">
                <div>
                  <p className="text-xs font-bold uppercase text-amber-700 dark:text-amber-400">DEMO Records</p>
                  <p className="mt-2 text-sm text-slate-700 dark:text-slate-200">
                    {dataHealth.counts.demo.buses} buses • {dataHealth.counts.demo.routes} routes • {dataHealth.counts.demo.stops} stops
                  </p>
                </div>
                {dataHealth.counts.demo.buses > 0 && (
                  <button
                    onClick={handlePurgeDemoData}
                    className="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-rose-700 shrink-0"
                  >
                    Purge Demo Data
                  </button>
                )}
              </div>
            </div>
          )}

          {dataHealth && (dataHealth.warnings.routes_missing_schedules.length > 0 || dataHealth.warnings.buses_without_routes.length > 0) && (
            <div className="rounded-2xl border border-amber-200 dark:border-amber-900 bg-amber-50/70 dark:bg-amber-950/30 p-4 text-xs text-amber-900 dark:text-amber-200 space-y-1">
              <p className="font-bold flex items-center gap-1.5">
                <AlertTriangle className="h-4 w-4 text-amber-600" /> Data Quality Warnings
              </p>
              {dataHealth.warnings.routes_missing_schedules.length > 0 && (
                <p>Routes missing schedules: {dataHealth.warnings.routes_missing_schedules.map((r) => r.code).join(', ')}</p>
              )}
              {dataHealth.warnings.buses_without_routes.length > 0 && (
                <p>Active buses without assigned route: {dataHealth.warnings.buses_without_routes.map((b) => b.bus_number).join(', ')}</p>
              )}
            </div>
          )}

          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 className="text-base font-bold text-slate-900 dark:text-white">Import Real DIU Transport CSV</h2>
                <p className="text-xs text-slate-500">All imported records are marked REAL (is_demo = false). Recommended order: stops → routes → route_stops → buses → schedules.</p>
              </div>
              <select
                value={importEntity}
                onChange={(e) => setImportEntity(e.target.value as typeof importEntity)}
                className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm font-medium"
              >
                <option value="stops">1. Stops CSV</option>
                <option value="routes">2. Routes CSV</option>
                <option value="route_stops">3. Route-Stops CSV</option>
                <option value="buses">4. Buses CSV</option>
                <option value="schedules">5. Schedules CSV</option>
              </select>
            </div>

            <textarea
              rows={7}
              value={csvText}
              onChange={(e) => setCsvText(e.target.value)}
              placeholder="Paste CSV headers and rows from templates/csv/*.csv..."
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-[#0B192C] p-3 font-mono text-xs"
            />

            <div className="flex flex-wrap gap-2.5">
              <button
                type="button"
                onClick={() => handleCsvImport(true)}
                className="rounded-xl border border-slate-300 dark:border-slate-700 px-4 py-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800"
              >
                Validate CSV (Dry Run)
              </button>
              <button
                type="button"
                onClick={() => handleCsvImport(false)}
                className="rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
              >
                Import Real Data
              </button>
            </div>

            {importResult && (
              <div className="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#0B192C] p-4 text-xs space-y-2">
                <p className="font-bold">
                  {importResult.dry_run ? 'Dry-Run Validation' : 'Import'} Result ({importResult.entity}): {importResult.imported_count} valid row(s)
                </p>
                {importResult.errors.length > 0 && (
                  <div className="text-rose-600 dark:text-rose-400 space-y-0.5">
                    {importResult.errors.map((err, i) => <p key={i}>• {err}</p>)}
                  </div>
                )}
                {importResult.warnings.length > 0 && (
                  <div className="text-amber-700 dark:text-amber-300 space-y-0.5">
                    {importResult.warnings.map((w, i) => <p key={i}>• {w}</p>)}
                  </div>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {/* GPS MONITOR */}
      {tab === 'gps' && (
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-[#0B192C] text-xs uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Bus</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Confidence</th>
                <th className="px-4 py-3">Contributors</th>
                <th className="px-4 py-3">Location Summary</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {gpsPositions.map((pos) => (
                <tr key={pos.id}>
                  <td className="px-4 py-3 font-semibold">{pos.bus?.bus_number || `Bus #${pos.bus_id}`}</td>
                  <td className="px-4 py-3"><StatusBadge status={pos.tracking_status} /></td>
                  <td className="px-4 py-3 font-mono">{Math.round(pos.confidence_score)}%</td>
                  <td className="px-4 py-3">{pos.active_contributors_count}</td>
                  <td className="px-4 py-3 text-slate-600 dark:text-slate-300">{pos.current_location_label || '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {/* USERS */}
      {tab === 'users' && (
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-[#0B192C] text-xs uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">User</th>
                <th className="px-4 py-3">Roles</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {users.map((u) => (
                <tr key={u.id}>
                  <td className="px-4 py-3">
                    <p className="font-semibold text-slate-900 dark:text-white">{u.name}</p>
                    <p className="text-xs text-slate-500">{u.email}</p>
                  </td>
                  <td className="px-4 py-3 text-xs">{u.roles.map((r) => r.display_name).join(', ')}</td>
                  <td className="px-4 py-3">
                    <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${u.status === 'active' ? 'bg-teal-50 text-teal-700 dark:bg-teal-950/60 dark:text-teal-300' : 'bg-rose-50 text-rose-700'}`}>
                      {u.status}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      onClick={() => handleToggleUserStatus(u)}
                      className="inline-flex items-center gap-1 rounded-lg border border-slate-200 dark:border-slate-700 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:hover:bg-slate-800"
                    >
                      {u.status === 'suspended' ? <CheckCircle2 className="h-3.5 w-3.5 text-teal-600" /> : <Ban className="h-3.5 w-3.5 text-rose-600" />}
                      {u.status === 'suspended' ? 'Activate' : 'Suspend'}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
