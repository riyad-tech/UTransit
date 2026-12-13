import React from 'react';
import type { TrackingStatus } from '@/types/utransit';

export function StatusBadge({ status }: { status: TrackingStatus }) {
  if (status === 'live') {
    return (
      <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 dark:bg-emerald-950/60 px-2.5 py-0.5 text-[11px] font-semibold tracking-wide text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
        <span className="h-2 w-2 rounded-full bg-emerald-500" />
        LIVE
      </span>
    );
  }

  if (status === 'estimated') {
    return (
      <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 dark:bg-amber-950/60 px-2.5 py-0.5 text-[11px] font-semibold tracking-wide text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
        <span className="h-2 w-2 rounded-full bg-amber-500" />
        ESTIMATED
      </span>
    );
  }

  return (
    <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 text-[11px] font-semibold tracking-wide text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
      <span className="h-2 w-2 rounded-full bg-slate-400" />
      OFFLINE
    </span>
  );
}
