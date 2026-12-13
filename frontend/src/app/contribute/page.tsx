'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { Radio, ShieldCheck, Square, AlertCircle, CheckCircle2, Smartphone } from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { apiRequest, ApiError } from '@/lib/api';
import type { BusItem } from '@/types/utransit';

interface ContributionFeedback {
  reportsSent: number;
  lastScore: number | null;
  busConfidence: number | null;
  busStatus: string | null;
  activeContributors: number | null;
  intervalSec: number;
  lastSentAt: string | null;
}

export default function ShareBusLocationPage() {
  const { user, loading: authLoading } = useAuth();
  const { pushToast } = useToast();

  const [buses, setBuses] = useState<BusItem[]>([]);
  const [selectedBusId, setSelectedBusId] = useState<string>('');
  const [confirmedOnBus, setConfirmedOnBus] = useState(false);
  const [privacyAccepted, setPrivacyAccepted] = useState(false);

  const [sessionId, setSessionId] = useState<number | null>(null);
  const [sharing, setSharing] = useState(false);
  const [geoError, setGeoError] = useState<string | null>(null);
  const [feedback, setFeedback] = useState<ContributionFeedback>({
    reportsSent: 0,
    lastScore: null,
    busConfidence: null,
    busStatus: null,
    activeContributors: null,
    intervalSec: 10,
    lastSentAt: null,
  });

  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const sharingRef = useRef(false);

  useEffect(() => {
    apiRequest<BusItem[]>('/buses?operational_status=active').then((res) => {
      setBuses(res.data);
      const params = new URLSearchParams(window.location.search);
      const preselect = params.get('bus');
      if (preselect) {
        setSelectedBusId(preselect);
      } else if (res.data[0]) {
        setSelectedBusId(String(res.data[0].id));
      }
    });
  }, []);

  const sendSingleFix = useCallback(
    (activeSessionId: number, busId: number) => {
      if (!navigator.geolocation) {
        setGeoError('Geolocation is not supported by this browser.');
        return;
      }

      navigator.geolocation.getCurrentPosition(
        async (pos) => {
          setGeoError(null);
          try {
            const speedKmh = pos.coords.speed != null && pos.coords.speed >= 0
              ? Number((pos.coords.speed * 3.6).toFixed(1))
              : null;

            const res = await apiRequest<{
              verification: { is_valid: boolean; overall_report_score: number };
              bus_live_status: { tracking_status: string; confidence_score: number; active_contributors_count: number };
              recommended_interval_seconds: number;
            }>('/gps/contribute', {
              method: 'POST',
              body: JSON.stringify({
                contribution_id: activeSessionId,
                bus_id: busId,
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
                accuracy: pos.coords.accuracy,
                speed: speedKmh,
                heading: pos.coords.heading != null && pos.coords.heading >= 0 ? pos.coords.heading : null,
                timestamp: new Date(pos.timestamp).toISOString(),
              }),
            });

            const nextInterval = res.data.recommended_interval_seconds || 10;
            setFeedback((prev) => ({
              reportsSent: prev.reportsSent + 1,
              lastScore: res.data.verification.overall_report_score,
              busConfidence: res.data.bus_live_status.confidence_score,
              busStatus: res.data.bus_live_status.tracking_status,
              activeContributors: res.data.bus_live_status.active_contributors_count,
              intervalSec: nextInterval,
              lastSentAt: new Date().toLocaleTimeString(),
            }));

            if (sharingRef.current) {
              timerRef.current = setTimeout(() => sendSingleFix(activeSessionId, busId), nextInterval * 1000);
            }
          } catch (err) {
            setGeoError(err instanceof ApiError ? err.message : 'Failed to send GPS fix.');
          }
        },
        (err) => {
          setGeoError(
            err.code === err.PERMISSION_DENIED
              ? 'Location permission was denied. Please enable location permission in your browser settings.'
              : `Location error: ${err.message}`
          );
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 }
      );
    },
    []
  );

  const handleStartSharing = async () => {
    if (!selectedBusId || !confirmedOnBus || !privacyAccepted) return;
    setGeoError(null);

    try {
      const res = await apiRequest<{ session: { id: number } }>('/gps/start-session', {
        method: 'POST',
        body: JSON.stringify({
          bus_id: Number(selectedBusId),
          confirmed_on_bus: true,
          privacy_consent_accepted: true,
          platform: 'web',
          device_fingerprint: `${navigator.platform}-${navigator.language}`,
        }),
      });

      const id = res.data.session.id;
      setSessionId(id);
      setSharing(true);
      sharingRef.current = true;
      pushToast({ kind: 'success', title: 'Live bus GPS sharing started' });
      sendSingleFix(id, Number(selectedBusId));
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Could not start session' });
    }
  };

  const handleStopSharing = async () => {
    sharingRef.current = false;
    setSharing(false);
    if (timerRef.current) {
      clearTimeout(timerRef.current);
      timerRef.current = null;
    }

    try {
      await apiRequest('/gps/stop-session', {
        method: 'POST',
        body: JSON.stringify({ contribution_id: sessionId, reason: 'user_stopped' }),
      });
      setSessionId(null);
      pushToast({ kind: 'info', title: 'Location sharing stopped' });
    } catch {
      // ignore
    }
  };

  useEffect(() => {
    return () => {
      sharingRef.current = false;
      if (timerRef.current) clearTimeout(timerRef.current);
    };
  }, []);

  if (!authLoading && !user) {
    return (
      <div className="mx-auto max-w-lg px-4 py-16 text-center space-y-4">
        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-50 dark:bg-teal-950/60 text-teal-600">
          <Radio className="h-6 w-6" />
        </div>
        <h1 className="text-xl font-bold text-slate-900 dark:text-white">Sign in to Share Bus Location</h1>
        <p className="text-sm text-slate-600 dark:text-slate-400">
          Only signed-in DIU students, faculty, and staff can voluntarily contribute bus GPS data.
        </p>
        <Link href="/login" className="inline-flex rounded-xl bg-[#2563EB] px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
          Sign in to Continue
        </Link>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-2xl px-4 py-8 sm:px-6 space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Share My Bus Location</h1>
        <p className="text-sm text-slate-500 dark:text-slate-400 mt-1">
          Help fellow DIU students track this bus in real time through voluntary, privacy-protected GPS crowdsourcing.
        </p>
      </div>

      {/* Privacy & Platform Honesty Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
        <div className="rounded-2xl border border-teal-200 dark:border-teal-900 bg-teal-50/70 dark:bg-teal-950/30 p-4 text-xs text-teal-900 dark:text-teal-200 space-y-1">
          <p className="font-bold flex items-center gap-1.5">
            <ShieldCheck className="h-4 w-4 text-teal-600" /> Privacy Guaranteed
          </p>
          <p>
            Your personal location and identity are <strong>never</strong> shown to other users. Only verified, route-matched bus coordinates are published.
          </p>
        </div>

        <div className="rounded-2xl border border-amber-200 dark:border-amber-900 bg-amber-50/70 dark:bg-amber-950/30 p-4 text-xs text-amber-900 dark:text-amber-200 space-y-1">
          <p className="font-bold flex items-center gap-1.5">
            <Smartphone className="h-4 w-4 text-amber-600" /> Browser / PWA Limitation
          </p>
          <p>
            Web browsers cannot guarantee continuous background GPS when the screen is locked. Keep this page open while riding, or use the UTransit Flutter app for background sharing.
          </p>
        </div>
      </div>

      {geoError && (
        <div className="rounded-xl border border-rose-200 dark:border-rose-900 bg-rose-50 dark:bg-rose-950/50 p-4 text-sm text-rose-700 dark:text-rose-300 flex items-start gap-2">
          <AlertCircle className="h-5 w-5 shrink-0 mt-0.5" />
          <span>{geoError}</span>
        </div>
      )}

      {!sharing ? (
        <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-6 space-y-5">
          <div>
            <label className="block text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-300 mb-1.5">
              1. Select Active DIU Bus
            </label>
            <select
              value={selectedBusId}
              onChange={(e) => setSelectedBusId(e.target.value)}
              className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3.5 py-2.5 text-sm"
            >
              {buses.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.bus_number} {b.name ? `(${b.name})` : ''} — {b.routes?.[0]?.name || 'Active Fleet'}
                </option>
              ))}
            </select>
          </div>

          <div className="space-y-3">
            <label className="flex items-start gap-3 cursor-pointer text-sm text-slate-700 dark:text-slate-200">
              <input
                type="checkbox"
                checked={confirmedOnBus}
                onChange={(e) => setConfirmedOnBus(e.target.checked)}
                className="mt-1 h-4 w-4 rounded border-slate-300 text-blue-600"
              />
              <span>I confirm I am physically travelling on this selected DIU bus right now.</span>
            </label>

            <label className="flex items-start gap-3 cursor-pointer text-sm text-slate-700 dark:text-slate-200">
              <input
                type="checkbox"
                checked={privacyAccepted}
                onChange={(e) => setPrivacyAccepted(e.target.checked)}
                className="mt-1 h-4 w-4 rounded border-slate-300 text-blue-600"
              />
              <span>
                I grant explicit location permission for this trip only and understand I can tap Stop Sharing at any time.
              </span>
            </label>
          </div>

          <button
            onClick={handleStartSharing}
            disabled={!selectedBusId || !confirmedOnBus || !privacyAccepted}
            className="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-teal-600 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-700 disabled:opacity-50 transition-colors"
          >
            <Radio className="h-4 w-4" />
            Start Sharing Bus Location
          </button>
        </div>
      ) : (
        <div className="rounded-2xl border-2 border-teal-500 bg-white dark:bg-[#0F1E33] p-6 space-y-5">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2.5">
              <span className="h-3 w-3 rounded-full bg-teal-500 animate-pulse" />
              <h2 className="text-lg font-bold text-slate-900 dark:text-white">Live GPS Contribution Active</h2>
            </div>
            <span className="rounded-full bg-teal-50 dark:bg-teal-950/60 px-3 py-1 text-xs font-semibold text-teal-700 dark:text-teal-300">
              Adaptive: every {feedback.intervalSec}s
            </span>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
            <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3">
              <p className="text-[11px] text-slate-500">Reports Sent</p>
              <p className="mt-1 text-xl font-bold">{feedback.reportsSent}</p>
            </div>
            <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3">
              <p className="text-[11px] text-slate-500">Fix Score</p>
              <p className="mt-1 text-xl font-bold text-blue-600">
                {feedback.lastScore != null ? `${Math.round(feedback.lastScore)}%` : '—'}
              </p>
            </div>
            <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3">
              <p className="text-[11px] text-slate-500">Bus Confidence</p>
              <p className="mt-1 text-xl font-bold text-teal-600">
                {feedback.busConfidence != null ? `${Math.round(feedback.busConfidence)}%` : '—'}
              </p>
            </div>
            <div className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3">
              <p className="text-[11px] text-slate-500">Contributors</p>
              <p className="mt-1 text-xl font-bold">{feedback.activeContributors ?? 1}</p>
            </div>
          </div>

          {feedback.lastSentAt && (
            <p className="text-xs text-slate-500 flex items-center gap-1.5">
              <CheckCircle2 className="h-4 w-4 text-teal-500" />
              Last verified transmission at {feedback.lastSentAt} • Bus status: <strong className="uppercase">{feedback.busStatus}</strong>
            </p>
          )}

          <button
            onClick={handleStopSharing}
            className="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-rose-600 px-5 py-3 text-sm font-semibold text-white hover:bg-rose-700 transition-colors"
          >
            <Square className="h-4 w-4 fill-current" />
            Stop Sharing Immediately
          </button>
        </div>
      )}
    </div>
  );
}
