'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { Search, MapPin, Bus, Star, Clock, Map } from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { apiRequest } from '@/lib/api';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Skeleton, EmptyState } from '@/components/ui/Feedback';
import type { RouteItem } from '@/types/utransit';

export default function RouteExplorerPage() {
  const { user } = useAuth();
  const { pushToast } = useToast();
  const [routes, setRoutes] = useState<RouteItem[]>([]);
  const [favRouteIds, setFavRouteIds] = useState<Set<number>>(new Set());
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const load = async () => {
      try {
        const res = await apiRequest<RouteItem[]>(`/routes${search ? `?q=${encodeURIComponent(search)}` : ''}`);
        setRoutes(res.data);
        if (user) {
          const fav = await apiRequest<{ routes: { route_id: number }[] }>('/favourites');
          setFavRouteIds(new Set(fav.data.routes.map((r) => r.route_id)));
        }
      } finally {
        setLoading(false);
      }
    };
    const timer = setTimeout(load, 200);
    return () => clearTimeout(timer);
  }, [search, user]);

  const toggleFavRoute = async (routeId: number) => {
    if (!user) {
      pushToast({ kind: 'info', title: 'Sign in to save favourite routes' });
      return;
    }
    const isFav = favRouteIds.has(routeId);
    try {
      if (isFav) {
        await apiRequest(`/favourites/route/${routeId}`, { method: 'DELETE' });
        const next = new Set(favRouteIds);
        next.delete(routeId);
        setFavRouteIds(next);
        pushToast({ kind: 'info', title: 'Removed from favourites' });
      } else {
        await apiRequest('/favourites', {
          method: 'POST',
          body: JSON.stringify({ type: 'route', target_id: routeId }),
        });
        const next = new Set(favRouteIds);
        next.add(routeId);
        setFavRouteIds(next);
        pushToast({ kind: 'success', title: 'Route saved to favourites' });
      }
    } catch {
      pushToast({ kind: 'error', title: 'Could not update favourite' });
    }
  };

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Route Explorer</h1>
          <p className="text-sm text-slate-500 dark:text-slate-400">
            Browse DIU transport corridors, stops, active buses, and departure schedules.
          </p>
        </div>
        <div className="relative w-full sm:w-80">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search route, stop, or destination..."
            className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0F1E33] pl-9 pr-3.5 py-2.5 text-sm"
          />
        </div>
      </div>

      {loading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <Skeleton className="h-56" />
          <Skeleton className="h-56" />
        </div>
      ) : routes.length === 0 ? (
        <EmptyState
          title="No routes found"
          description="Try searching with another stop name, origin, or destination."
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
          {routes.map((route) => {
            const isFav = favRouteIds.has(route.id);
            return (
              <div
                key={route.id}
                className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 flex flex-col justify-between gap-4"
              >
                <div>
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-center gap-2.5">
                      <span
                        className="h-3.5 w-3.5 rounded-full shrink-0"
                        style={{ backgroundColor: route.color_hex }}
                      />
                      <div>
                        <span className="text-xs font-mono font-semibold text-slate-500">{route.code}</span>
                        <h2 className="text-base font-bold text-slate-900 dark:text-white">{route.name}</h2>
                      </div>
                    </div>
                    <button
                      onClick={() => toggleFavRoute(route.id)}
                      className={`rounded-lg p-2 border transition-colors ${
                        isFav
                          ? 'border-amber-300 bg-amber-50 dark:bg-amber-950/50 text-amber-500'
                          : 'border-slate-200 dark:border-slate-700 text-slate-400 hover:text-amber-500'
                      }`}
                      aria-label="Toggle favourite route"
                    >
                      <Star className={`h-4 w-4 ${isFav ? 'fill-current' : ''}`} />
                    </button>
                  </div>

                  <p className="mt-2 text-xs text-slate-500 dark:text-slate-400 flex items-center gap-3">
                    <span>{route.distance_km} km</span>
                    <span className="inline-flex items-center gap-1">
                      <Clock className="h-3.5 w-3.5" /> ~{route.estimated_duration_min} min
                    </span>
                  </p>

                  {/* Ordered Stops */}
                  {route.stops && route.stops.length > 0 && (
                    <div className="mt-4 flex flex-wrap items-center gap-1.5">
                      {route.stops.map((s, idx) => (
                        <React.Fragment key={s.id}>
                          <span className="inline-flex items-center gap-1 rounded-lg bg-slate-100 dark:bg-slate-800 px-2 py-1 text-xs font-medium text-slate-700 dark:text-slate-300">
                            <MapPin className="h-3 w-3 text-blue-600" />
                            {s.name}
                          </span>
                          {idx < route.stops!.length - 1 && (
                            <span className="text-slate-400 text-xs">→</span>
                          )}
                        </React.Fragment>
                      ))}
                    </div>
                  )}
                </div>

                {/* Operating Buses */}
                <div className="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                  <div className="flex flex-wrap gap-2">
                    {(route.buses || []).map((b) => (
                      <span key={b.id} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 dark:border-slate-700 px-2.5 py-1 text-xs font-semibold">
                        <Bus className="h-3.5 w-3.5 text-slate-500" />
                        {b.bus_number}
                        <StatusBadge status={b.live_position?.tracking_status || 'offline'} />
                      </span>
                    ))}
                  </div>
                  <Link
                    href="/map"
                    className="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                  >
                    <Map className="h-3.5 w-3.5" /> Track on Map
                  </Link>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
