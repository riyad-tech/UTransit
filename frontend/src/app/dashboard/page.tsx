'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import {
  Map,
  Radio,
  Bus,
  Route as RouteIcon,
  Star,
  Megaphone,
  CalendarClock,
  ArrowRight,
} from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { apiRequest } from '@/lib/api';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Skeleton } from '@/components/ui/Feedback';
import type { AnnouncementItem, BusItem, RouteItem, ScheduleItem } from '@/types/utransit';

interface DashboardState {
  buses: BusItem[];
  routes: RouteItem[];
  announcements: AnnouncementItem[];
  schedules: ScheduleItem[];
  favBuses: { id: number; bus: BusItem }[];
}

export default function StudentDashboardPage() {
  const { user } = useAuth();
  const [data, setData] = useState<DashboardState | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const load = async () => {
      try {
        const [busesRes, routesRes, annRes, schedRes] = await Promise.all([
          apiRequest<BusItem[]>('/buses'),
          apiRequest<RouteItem[]>('/routes'),
          apiRequest<AnnouncementItem[]>('/announcements'),
          apiRequest<ScheduleItem[]>('/schedules'),
        ]);

        let favBuses: { id: number; bus: BusItem }[] = [];
        if (user) {
          try {
            const favRes = await apiRequest<{ buses: { id: number; bus: BusItem }[] }>('/favourites');
            favBuses = favRes.data.buses;
          } catch {
            // ignore
          }
        }

        setData({
          buses: busesRes.data,
          routes: routesRes.data,
          announcements: annRes.data,
          schedules: schedRes.data,
          favBuses,
        });
      } finally {
        setLoading(false);
      }
    };
    load();
  }, [user]);

  if (loading) {
    return (
      <div className="mx-auto max-w-7xl px-4 py-8 space-y-6">
        <Skeleton className="h-24 w-full" />
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Skeleton className="h-44" />
          <Skeleton className="h-44" />
          <Skeleton className="h-44" />
        </div>
      </div>
    );
  }

  const liveCount = data?.buses.filter((b) => b.live_position?.tracking_status === 'live').length ?? 0;
  const estCount = data?.buses.filter((b) => b.live_position?.tracking_status === 'estimated').length ?? 0;

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-8">
      {/* Welcome Banner */}
      <div className="rounded-2xl bg-[#102A43] text-white p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center justify-between gap-5">
        <div>
          <p className="text-xs font-semibold uppercase tracking-wider text-teal-300">
            Daffodil International University • UTransit
          </p>
          <h1 className="mt-1 text-2xl sm:text-3xl font-bold">
            {user ? `Welcome back, ${user.name}` : 'Welcome to UTransit'}
          </h1>
          <p className="mt-1 text-sm text-slate-300">
            {liveCount} live GPS buses • {estCount} schedule-estimated • {data?.routes.length ?? 0} active routes
          </p>
        </div>
        <div className="flex flex-wrap gap-2.5">
          <Link
            href="/map"
            className="inline-flex items-center gap-2 rounded-xl bg-[#2563EB] px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500"
          >
            <Map className="h-4 w-4" />
            Live Map
          </Link>
          <Link
            href="/contribute"
            className="inline-flex items-center gap-2 rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-500"
          >
            <Radio className="h-4 w-4" />
            Share My Bus Location
          </Link>
        </div>
      </div>

      {/* KPI Row */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5">
          <p className="text-xs font-semibold uppercase text-slate-500">Live Buses</p>
          <p className="mt-2 text-3xl font-bold text-teal-600 dark:text-teal-400">{liveCount}</p>
          <p className="text-xs text-slate-500 mt-1">{estCount} estimated right now</p>
        </div>
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5">
          <p className="text-xs font-semibold uppercase text-slate-500">Active Routes</p>
          <p className="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{data?.routes.length ?? 0}</p>
          <p className="text-xs text-slate-500 mt-1">Across DSC &amp; Dhaka corridors</p>
        </div>
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5">
          <p className="text-xs font-semibold uppercase text-slate-500">Favourite Buses</p>
          <p className="mt-2 text-3xl font-bold text-blue-600 dark:text-blue-400">{data?.favBuses.length ?? 0}</p>
          <p className="text-xs text-slate-500 mt-1">{user ? 'Saved for quick tracking' : 'Sign in to save favourites'}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5">
          <p className="text-xs font-semibold uppercase text-slate-500">Announcements</p>
          <p className="mt-2 text-3xl font-bold text-slate-900 dark:text-white">{data?.announcements.length ?? 0}</p>
          <p className="text-xs text-slate-500 mt-1">Active transport notices</p>
        </div>
      </div>

      {/* Main Grid */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Nearest / Active Buses */}
        <div className="lg:col-span-2 space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
              <Bus className="h-4 w-4 text-blue-600" /> Active DIU Buses
            </h2>
            <Link href="/map" className="text-xs font-semibold text-blue-600 dark:text-blue-400 inline-flex items-center gap-1 hover:underline">
              View on Live Map <ArrowRight className="h-3.5 w-3.5" />
            </Link>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            {(data?.buses || []).slice(0, 6).map((bus) => (
              <div
                key={bus.id}
                className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 flex flex-col justify-between"
              >
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <p className="font-bold text-slate-900 dark:text-white">{bus.bus_number}</p>
                    <StatusBadge status={bus.live_position?.tracking_status || 'offline'} />
                  </div>
                  <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {bus.routes?.[0]?.name || 'Unassigned route'}
                  </p>
                </div>
                <div className="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs">
                  <span className="text-slate-500 truncate">
                    {bus.live_position?.next_stop?.name
                      ? `Next: ${bus.live_position.next_stop.name}`
                      : 'Awaiting live GPS'}
                  </span>
                  {bus.live_position?.next_stop_eta_minutes != null && (
                    <span className="font-semibold text-blue-600 dark:text-blue-400 shrink-0 ml-2">
                      ~{bus.live_position.next_stop_eta_minutes} min
                    </span>
                  )}
                </div>
              </div>
            ))}
          </div>

          {/* Upcoming Scheduled Buses */}
          <div className="pt-2 space-y-3">
            <h2 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
              <CalendarClock className="h-4 w-4 text-teal-600" /> Upcoming Scheduled Departures
            </h2>
            <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] divide-y divide-slate-100 dark:divide-slate-800">
              {(data?.schedules || []).slice(0, 5).map((sc) => (
                <div key={sc.id} className="px-4 py-3 flex items-center justify-between text-sm">
                  <div>
                    <p className="font-semibold text-slate-900 dark:text-white">{sc.route?.name}</p>
                    <p className="text-xs text-slate-500">
                      {sc.direction.toUpperCase()} {sc.bus ? `• ${sc.bus.bus_number}` : ''}
                    </p>
                  </div>
                  <span className="rounded-lg bg-slate-100 dark:bg-slate-800 px-2.5 py-1 font-mono text-xs font-semibold">
                    {sc.departure_time.slice(0, 5)}
                  </span>
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* Right Column: Announcements & Favourites */}
        <div className="space-y-6">
          <div className="space-y-3">
            <h2 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
              <Megaphone className="h-4 w-4 text-amber-500" /> Transport Notices
            </h2>
            <div className="space-y-2.5">
              {(data?.announcements || []).slice(0, 4).map((a) => (
                <div key={a.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4">
                  <span className="inline-block rounded-full bg-blue-50 dark:bg-blue-950/60 px-2 py-0.5 text-[10px] font-semibold uppercase text-blue-700 dark:text-blue-300">
                    {a.category.replace('_', ' ')}
                  </span>
                  <h3 className="mt-1.5 text-sm font-bold text-slate-900 dark:text-white">{a.title}</h3>
                  <p className="mt-1 text-xs text-slate-600 dark:text-slate-400 leading-relaxed">{a.body}</p>
                </div>
              ))}
            </div>
          </div>

          <div className="space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <Star className="h-4 w-4 text-amber-500" /> Favourite Buses
              </h2>
              <Link href="/routes" className="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                Manage
              </Link>
            </div>
            {data?.favBuses && data.favBuses.length > 0 ? (
              <div className="space-y-2">
                {data.favBuses.map((f) => (
                  <div key={f.id} className="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] px-4 py-3 flex items-center justify-between">
                    <span className="text-sm font-semibold">{f.bus.bus_number}</span>
                    <StatusBadge status={f.bus.live_position?.tracking_status || 'offline'} />
                  </div>
                ))}
              </div>
            ) : (
              <div className="rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-4 text-xs text-slate-500">
                {user
                  ? 'Save your daily buses or routes in the Route Explorer for quick access.'
                  : 'Sign in to save favourite buses, routes, and arrival alerts.'}
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
