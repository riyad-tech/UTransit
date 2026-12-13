'use client';

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Link from 'next/link';
import * as maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import {
  Search,
  Users,
  Clock,
  Gauge,
  MapPin,
  X,
  Crosshair,
  Radio,
  RefreshCw,
  AlertTriangle,
  Bus,
  Signal,
  WifiOff,
} from 'lucide-react';
import { apiRequest } from '@/lib/api';
import { getRealtimeClient } from '@/lib/realtime';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Skeleton } from '@/components/ui/Feedback';
import type { BusItem, RouteItem, Stop, TrackingStatus } from '@/types/utransit';

interface LiveMapPayload {
  summary: {
    total_active_buses: number;
    live_buses: number;
    estimated_buses: number;
    offline_buses: number;
    active_contributors: number;
    active_routes: number;
    demo_data_present: boolean;
  };
  buses: BusItem[];
  routes: RouteItem[];
  stops: Stop[];
  generated_at: string;
}

const DEFAULT_CENTER: [number, number] = [90.355, 23.835];

export function LiveBusMap() {
  const mapContainerRef = useRef<HTMLDivElement | null>(null);
  const mapRef = useRef<maplibregl.Map | null>(null);
  const markersRef = useRef<Map<number, maplibregl.Marker>>(new Map());

  const [data, setData] = useState<LiveMapPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState<'all' | TrackingStatus>('all');
  const [selectedBusId, setSelectedBusId] = useState<number | null>(null);
  const [followBus, setFollowBus] = useState(false);

  const fetchLiveMap = useCallback(async (manual = false) => {
    if (manual) setRefreshing(true);
    try {
      const res = await apiRequest<LiveMapPayload>('/live/map');
      setData(res.data);
      setError(null);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Unable to reach UTransit live tracking service.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, []);

  useEffect(() => {
    fetchLiveMap();
    const interval = setInterval(() => fetchLiveMap(false), 15000);

    const echo = getRealtimeClient();
    if (echo) {
      echo.channel('utransit.live').listen('.bus.position.updated', () => {
        fetchLiveMap(false);
      });
    }

    return () => {
      clearInterval(interval);
      if (echo) {
        echo.leave('utransit.live');
      }
    };
  }, [fetchLiveMap]);

  // Initialize MapLibre GL JS
  useEffect(() => {
    if (!mapContainerRef.current || mapRef.current) return;

    const map = new maplibregl.Map({
      container: mapContainerRef.current,
      style: {
        version: 8,
        sources: {
          osm: {
            type: 'raster',
            tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
            tileSize: 256,
            attribution: '&copy; OpenStreetMap contributors',
          },
        },
        layers: [
          {
            id: 'osm-tiles',
            type: 'raster',
            source: 'osm',
          },
        ],
      },
      center: DEFAULT_CENTER,
      zoom: 11.4,
    });

    map.addControl(new maplibregl.NavigationControl({ visualizePitch: true }), 'top-right');
    mapRef.current = map;

    return () => {
      markersRef.current.forEach((m) => m.remove());
      markersRef.current.clear();
      map.remove();
      mapRef.current = null;
    };
  }, []);

  const filteredBuses = useMemo(() => {
    if (!data) return [];
    const q = search.trim().toLowerCase();
    return data.buses.filter((bus) => {
      const st = bus.live_position?.tracking_status || 'offline';
      if (statusFilter !== 'all' && st !== statusFilter) return false;
      if (!q) return true;
      return (
        bus.bus_number.toLowerCase().includes(q) ||
        (bus.name || '').toLowerCase().includes(q) ||
        (bus.routes || []).some(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            r.origin_name.toLowerCase().includes(q) ||
            r.destination_name.toLowerCase().includes(q)
        )
      );
    });
  }, [data, search, statusFilter]);

  const selectedBus = useMemo(
    () => data?.buses.find((b) => b.id === selectedBusId) || null,
    [data, selectedBusId]
  );

  // Sync routes, stops, and bus markers onto MapLibre
  useEffect(() => {
    const map = mapRef.current;
    if (!map || !data) return;

    const renderLayers = () => {
      const routeFeatures = data.routes
        .filter((r) => r.geometry_geojson && r.geometry_geojson.coordinates?.length >= 2)
        .map((r) => ({
          type: 'Feature' as const,
          properties: { id: r.id, color: r.color_hex || '#2563EB', name: r.name },
          geometry: r.geometry_geojson!,
        }));

      const routeFc = { type: 'FeatureCollection' as const, features: routeFeatures };
      if (map.getSource('utransit-routes')) {
        (map.getSource('utransit-routes') as maplibregl.GeoJSONSource).setData(routeFc);
      } else {
        map.addSource('utransit-routes', { type: 'geojson', data: routeFc });
        map.addLayer({
          id: 'utransit-routes-line',
          type: 'line',
          source: 'utransit-routes',
          layout: { 'line-join': 'round', 'line-cap': 'round' },
          paint: {
            'line-color': ['get', 'color'],
            'line-width': 4,
            'line-opacity': 0.8,
          },
        });
      }

      const stopFc = {
        type: 'FeatureCollection' as const,
        features: data.stops.map((s) => ({
          type: 'Feature' as const,
          properties: { name: s.name, is_campus: s.is_campus_stop },
          geometry: { type: 'Point' as const, coordinates: [s.longitude, s.latitude] },
        })),
      };

      if (map.getSource('utransit-stops')) {
        (map.getSource('utransit-stops') as maplibregl.GeoJSONSource).setData(stopFc);
      } else {
        map.addSource('utransit-stops', { type: 'geojson', data: stopFc });
        map.addLayer({
          id: 'utransit-stops-circle',
          type: 'circle',
          source: 'utransit-stops',
          paint: {
            'circle-radius': ['case', ['get', 'is_campus'], 7, 5],
            'circle-color': ['case', ['get', 'is_campus'], '#059669', '#102A43'],
            'circle-stroke-width': 2,
            'circle-stroke-color': '#FFFFFF',
          },
        });
      }

      const activeIds = new Set<number>();
      filteredBuses.forEach((bus) => {
        const pos = bus.live_position;
        if (!pos || pos.latitude === null || pos.longitude === null) return;
        activeIds.add(bus.id);

        const color = bus.routes?.[0]?.color_hex || '#2563EB';
        const status = pos.tracking_status;
        const ringColor = status === 'live' ? '#10B981' : status === 'estimated' ? '#F59E0B' : '#64748B';

        let marker = markersRef.current.get(bus.id);
        if (!marker) {
          const el = document.createElement('button');
          el.type = 'button';
          el.className = 'utransit-bus-marker flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold text-white shadow-lg border-2 border-white cursor-pointer transition-transform hover:scale-110';
          el.style.backgroundColor = color;
          el.style.boxShadow = `0 0 0 3px ${ringColor}55, 0 6px 16px rgba(16,42,67,0.28)`;

          const dot = document.createElement('span');
          dot.style.width = '7px';
          dot.style.height = '7px';
          dot.style.borderRadius = '9999px';
          dot.style.background = status === 'live' ? '#6EE7B7' : status === 'estimated' ? '#FDE68A' : '#CBD5E1';
          dot.style.display = 'inline-block';

          const label = document.createElement('span');
          label.textContent = bus.bus_number;

          el.appendChild(dot);
          el.appendChild(label);

          el.addEventListener('click', () => {
            setSelectedBusId(bus.id);
            map.flyTo({ center: [pos.longitude!, pos.latitude!], zoom: 13.5, duration: 650 });
          });

          marker = new maplibregl.Marker({ element: el })
            .setLngLat([pos.longitude, pos.latitude])
            .addTo(map);
          markersRef.current.set(bus.id, marker);
        } else {
          marker.setLngLat([pos.longitude, pos.latitude]);
        }
      });

      markersRef.current.forEach((marker, id) => {
        if (!activeIds.has(id)) {
          marker.remove();
          markersRef.current.delete(id);
        }
      });
    };

    if (map.isStyleLoaded()) {
      renderLayers();
    } else {
      map.once('load', renderLayers);
    }
  }, [data, filteredBuses]);

  useEffect(() => {
    if (!followBus || !selectedBus?.live_position || !mapRef.current) return;
    const { latitude, longitude } = selectedBus.live_position;
    if (latitude !== null && longitude !== null) {
      mapRef.current.flyTo({ center: [longitude, latitude], zoom: 14, duration: 700 });
    }
  }, [followBus, selectedBus?.live_position]);

  const handleSelectBusFromList = (bus: BusItem) => {
    setSelectedBusId(bus.id);
    const pos = bus.live_position;
    if (pos?.latitude && pos?.longitude && mapRef.current) {
      mapRef.current.flyTo({ center: [pos.longitude, pos.latitude], zoom: 13.5, duration: 650 });
    }
  };

  return (
    <div className="mx-auto max-w-[1440px] px-4 py-6 sm:px-6 lg:px-8 space-y-6">
      {/* Page Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2.5">
            <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
              Live Bus Tracking
            </h1>
            {data?.summary.demo_data_present && (
              <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                <AlertTriangle className="h-3 w-3" />
                DEMO DATA
              </span>
            )}
          </div>
          <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
            Real-time DIU campus bus positions verified through voluntary passenger GPS contributions.
          </p>
        </div>

        <div className="flex items-center gap-2.5">
          <button
            onClick={() => fetchLiveMap(true)}
            disabled={refreshing}
            className="inline-flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#0F1E33] px-3.5 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors shadow-xs"
          >
            <RefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} />
            Refresh
          </button>
          <Link
            href="/share-gps"
            className="inline-flex items-center gap-2 rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition-colors shadow-xs"
          >
            <Radio className="h-4 w-4" />
            Share GPS
          </Link>
        </div>
      </div>

      {/* Summary KPI Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 sm:p-5 shadow-xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
              Live Buses
            </span>
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400">
              <Signal className="h-4 w-4" />
            </span>
          </div>
          <p className="mt-2 text-2xl sm:text-3xl font-bold text-emerald-600 dark:text-emerald-400">
            {data?.summary.live_buses ?? 0}
          </p>
          <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Verified live GPS</p>
        </div>

        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 sm:p-5 shadow-xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
              Estimated Buses
            </span>
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400">
              <Clock className="h-4 w-4" />
            </span>
          </div>
          <p className="mt-2 text-2xl sm:text-3xl font-bold text-amber-600 dark:text-amber-400">
            {data?.summary.estimated_buses ?? 0}
          </p>
          <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Schedule-aware estimates</p>
        </div>

        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 sm:p-5 shadow-xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
              Offline Buses
            </span>
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
              <WifiOff className="h-4 w-4" />
            </span>
          </div>
          <p className="mt-2 text-2xl sm:text-3xl font-bold text-slate-700 dark:text-slate-200">
            {data?.summary.offline_buses ?? 0}
          </p>
          <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Awaiting contributors</p>
        </div>

        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4 sm:p-5 shadow-xs">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
              Contributors
            </span>
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400">
              <Users className="h-4 w-4" />
            </span>
          </div>
          <p className="mt-2 text-2xl sm:text-3xl font-bold text-[#2563EB] dark:text-blue-400">
            {data?.summary.active_contributors ?? 0}
          </p>
          <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
            Across {data?.summary.active_routes ?? 0} active routes
          </p>
        </div>
      </div>

      {/* Main Split Dashboard: Bus List + Interactive Map */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        {/* Left Sidebar: Search, Filters & Bus Cards */}
        <section className="lg:col-span-4 xl:col-span-4 flex flex-col rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] shadow-xs overflow-hidden max-h-[660px]">
          <div className="p-4 border-b border-slate-200 dark:border-slate-800 space-y-3">
            <div className="relative">
              <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search bus number, route, stop..."
                className="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#0B192C] pl-10 pr-3.5 py-2.5 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:border-blue-600 focus:bg-white dark:focus:bg-[#0B192C] focus:outline-none focus:ring-2 focus:ring-blue-600/15"
              />
            </div>

            <div className="grid grid-cols-4 gap-1.5 rounded-xl bg-slate-100 dark:bg-[#0B192C] p-1">
              {(['all', 'live', 'estimated', 'offline'] as const).map((st) => (
                <button
                  key={st}
                  onClick={() => setStatusFilter(st)}
                  className={`rounded-lg py-1.5 text-xs font-semibold capitalize transition-all ${
                    statusFilter === st
                      ? 'bg-[#102A43] dark:bg-blue-600 text-white shadow-xs'
                      : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                  }`}
                >
                  {st}
                </button>
              ))}
            </div>
          </div>

          <div className="flex-1 overflow-y-auto p-3 space-y-2.5">
            {loading && (
              <div className="space-y-3 p-1">
                <Skeleton className="h-24 w-full" />
                <Skeleton className="h-24 w-full" />
                <Skeleton className="h-24 w-full" />
              </div>
            )}

            {error && (
              <div className="rounded-xl border border-rose-200 dark:border-rose-900 bg-rose-50 dark:bg-rose-950/40 p-4 text-sm text-rose-700 dark:text-rose-300">
                {error}
              </div>
            )}

            {!loading && !error && filteredBuses.length === 0 && (
              <div className="py-12 text-center text-sm text-slate-500">
                No buses match your search or status filter.
              </div>
            )}

            {filteredBuses.map((bus) => {
              const pos = bus.live_position;
              const route = bus.routes?.[0];
              const isSelected = selectedBusId === bus.id;
              return (
                <button
                  key={bus.id}
                  type="button"
                  onClick={() => handleSelectBusFromList(bus)}
                  className={`w-full text-left rounded-xl border p-3.5 transition-all ${
                    isSelected
                      ? 'border-blue-500 bg-blue-50/60 dark:bg-blue-950/40 ring-2 ring-blue-500/15'
                      : 'border-slate-200/90 dark:border-slate-800 bg-white dark:bg-[#0B192C]/60 hover:border-slate-300 dark:hover:border-slate-700 hover:bg-slate-50/70 dark:hover:bg-slate-800/40'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 min-w-0">
                      <span
                        className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-white shadow-xs"
                        style={{ backgroundColor: route?.color_hex || '#2563EB' }}
                      >
                        <Bus className="h-3.5 w-3.5" />
                      </span>
                      <div className="min-w-0">
                        <div className="flex items-center gap-1.5">
                          <span className="font-bold text-sm text-slate-900 dark:text-white truncate">
                            {bus.bus_number}
                          </span>
                          {bus.is_demo && (
                            <span className="rounded bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 text-[9px] font-semibold uppercase text-slate-500">
                              DEMO
                            </span>
                          )}
                        </div>
                        <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                          {route?.name || 'Unassigned Route'}
                        </p>
                      </div>
                    </div>
                    <StatusBadge status={pos?.tracking_status || 'offline'} />
                  </div>

                  <div className="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between text-xs text-slate-600 dark:text-slate-400 gap-2">
                    <span className="inline-flex items-center gap-1 truncate">
                      <MapPin className="h-3.5 w-3.5 text-slate-400 shrink-0" />
                      <span className="truncate">
                        {pos?.next_stop?.name || pos?.current_location_label || 'Awaiting GPS'}
                      </span>
                    </span>
                    <div className="flex items-center gap-2.5 shrink-0">
                      {(pos?.active_contributors_count ?? 0) > 0 && (
                        <span className="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
                          <Users className="h-3 w-3" />
                          {pos?.active_contributors_count}
                        </span>
                      )}
                      {pos?.next_stop_eta_minutes != null && (
                        <span className="font-semibold text-[#2563EB] dark:text-blue-400">
                          ~{pos.next_stop_eta_minutes} min
                        </span>
                      )}
                    </div>
                  </div>
                </button>
              );
            })}
          </div>
        </section>

        {/* Right Panel: Large Interactive MapLibre Map */}
        <section className="lg:col-span-8 xl:col-span-8 relative rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-[#0B192C] overflow-hidden shadow-xs min-h-[480px] lg:min-h-[660px]">
          <div ref={mapContainerRef} className="absolute inset-0 h-full w-full" />

          {/* Floating Map Legend */}
          <div className="absolute top-3 left-3 z-10 hidden sm:flex items-center gap-3 rounded-xl border border-slate-200/90 dark:border-slate-700 bg-white/95 dark:bg-[#0F1E33]/95 backdrop-blur px-3 py-2 text-[11px] font-medium text-slate-700 dark:text-slate-200 shadow-sm">
            <span className="inline-flex items-center gap-1.5">
              <span className="h-2.5 w-2.5 rounded-full bg-emerald-500" /> Live GPS
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="h-2.5 w-2.5 rounded-full bg-amber-500" /> Estimated
            </span>
            <span className="inline-flex items-center gap-1.5">
              <span className="h-2.5 w-2.5 rounded-full bg-slate-400" /> Offline
            </span>
          </div>

          {/* Selected Bus Detail Panel */}
          {selectedBus && (
            <div className="absolute bottom-4 left-4 right-4 sm:left-auto sm:right-4 sm:w-[370px] z-20 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white/95 dark:bg-[#0F1E33]/95 backdrop-blur p-5 shadow-xl">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <div className="flex items-center gap-2">
                    <h2 className="text-base font-bold text-slate-900 dark:text-white">
                      {selectedBus.bus_number}
                    </h2>
                    <StatusBadge status={selectedBus.live_position?.tracking_status || 'offline'} />
                  </div>
                  <p className="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">
                    {selectedBus.routes?.[0]?.name || 'No route assigned'}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => {
                    setSelectedBusId(null);
                    setFollowBus(false);
                  }}
                  className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800"
                  aria-label="Close bus details"
                >
                  <X className="h-4 w-4" />
                </button>
              </div>

              <div className="mt-4 grid grid-cols-2 gap-2.5 text-xs">
                <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3 border border-slate-100 dark:border-slate-800">
                  <p className="text-slate-500 flex items-center gap-1">
                    <MapPin className="h-3.5 w-3.5" /> Next Stop
                  </p>
                  <p className="mt-1 font-semibold text-slate-900 dark:text-white truncate">
                    {selectedBus.live_position?.next_stop?.name || '—'}
                  </p>
                </div>
                <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3 border border-slate-100 dark:border-slate-800">
                  <p className="text-slate-500 flex items-center gap-1">
                    <Clock className="h-3.5 w-3.5" /> Estimated Arrival
                  </p>
                  <p className="mt-1 font-semibold text-[#2563EB] dark:text-blue-400">
                    {selectedBus.live_position?.next_stop_eta_minutes != null
                      ? `${selectedBus.live_position.next_stop_eta_minutes} min`
                      : 'Unavailable'}
                  </p>
                </div>
                <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3 border border-slate-100 dark:border-slate-800">
                  <p className="text-slate-500 flex items-center gap-1">
                    <Gauge className="h-3.5 w-3.5" /> Speed
                  </p>
                  <p className="mt-1 font-semibold text-slate-900 dark:text-white">
                    {selectedBus.live_position?.speed_kmh != null
                      ? `${Math.round(selectedBus.live_position.speed_kmh)} km/h`
                      : 'N/A'}
                  </p>
                </div>
                <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3 border border-slate-100 dark:border-slate-800">
                  <p className="text-slate-500 flex items-center gap-1">
                    <Users className="h-3.5 w-3.5" /> GPS Contributors
                  </p>
                  <p className="mt-1 font-semibold text-emerald-600 dark:text-emerald-400">
                    {selectedBus.live_position?.active_contributors_count ?? 0} active
                  </p>
                </div>
              </div>

              <div className="mt-3.5">
                <div className="flex items-center justify-between text-xs mb-1">
                  <span className="text-slate-500">GPS Reliability</span>
                  <span className="font-semibold text-slate-800 dark:text-slate-200">
                    {Math.round(selectedBus.live_position?.confidence_score ?? 0)}%
                  </span>
                </div>
                <div className="h-2 w-full rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                  <div
                    className="h-full rounded-full bg-emerald-500 transition-all"
                    style={{
                      width: `${Math.min(100, Math.round(selectedBus.live_position?.confidence_score ?? 0))}%`,
                    }}
                  />
                </div>
                <p className="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                  {selectedBus.live_position?.last_gps_at
                    ? `Last GPS update: ${new Date(selectedBus.live_position.last_gps_at).toLocaleTimeString()}`
                    : selectedBus.live_position?.current_location_label || 'Schedule-based demo estimate'}
                </p>
              </div>

              <div className="mt-4 flex gap-2">
                <button
                  type="button"
                  onClick={() => setFollowBus((f) => !f)}
                  className={`flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition-colors ${
                    followBus
                      ? 'bg-[#102A43] text-white'
                      : 'border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800'
                  }`}
                >
                  <Crosshair className="h-3.5 w-3.5" />
                  {followBus ? 'Following' : 'Follow Bus'}
                </button>
                <Link
                  href={`/share-gps?bus=${selectedBus.id}`}
                  className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#2563EB] px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                >
                  <Radio className="h-3.5 w-3.5" />
                  I&apos;m on this Bus
                </Link>
              </div>
            </div>
          )}
        </section>
      </div>
    </div>
  );
}
