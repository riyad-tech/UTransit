'use client';

import React, { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { Bell, CheckCheck } from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { apiRequest } from '@/lib/api';
import { EmptyState, Skeleton } from '@/components/ui/Feedback';

interface NotificationRow {
  id: number;
  type: string;
  title: string;
  body: string;
  read_at: string | null;
  created_at: string;
}

export default function NotificationsPage() {
  const { user, loading: authLoading } = useAuth();
  const [items, setItems] = useState<NotificationRow[]>([]);
  const [unread, setUnread] = useState(0);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    if (!user) {
      setLoading(false);
      return;
    }
    try {
      const res = await apiRequest<{ notifications: NotificationRow[]; unread_count: number }>('/notifications');
      setItems(res.data.notifications);
      setUnread(res.data.unread_count);
    } finally {
      setLoading(false);
    }
  }, [user]);

  useEffect(() => {
    if (!authLoading) load();
  }, [authLoading, load]);

  const markRead = async (id: number) => {
    await apiRequest(`/notifications/${id}/read`, { method: 'POST' });
    load();
  };

  const markAll = async () => {
    await apiRequest('/notifications/read-all', { method: 'POST' });
    load();
  };

  if (authLoading || loading) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-8 space-y-3">
        <Skeleton className="h-10 w-56" />
        <Skeleton className="h-24 w-full" />
        <Skeleton className="h-24 w-full" />
      </div>
    );
  }

  if (!user) {
    return (
      <div className="mx-auto max-w-lg px-4 py-16">
        <EmptyState
          icon={<Bell className="h-6 w-6" />}
          title="Sign in for Bus Alerts"
          description="Receive approaching bus notifications, delay alerts, schedule changes, and DIU transport notices."
          action={<Link href="/login" className="rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white">Sign in</Link>}
        />
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-3xl px-4 py-8 sm:px-6 space-y-5">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Notifications</h1>
          <p className="text-sm text-slate-500">{unread} unread alert{unread === 1 ? '' : 's'}</p>
        </div>
        {unread > 0 && (
          <button
            onClick={markAll}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-slate-800"
          >
            <CheckCheck className="h-4 w-4 text-teal-600" /> Mark all read
          </button>
        )}
      </div>

      {items.length === 0 ? (
        <EmptyState
          icon={<Bell className="h-6 w-6" />}
          title="You're all caught up"
          description="Bus arrival alerts, route updates, and official DIU announcements will appear here."
        />
      ) : (
        <div className="space-y-3">
          {items.map((n) => (
            <div
              key={n.id}
              onClick={() => !n.read_at && markRead(n.id)}
              className={`cursor-pointer rounded-2xl border p-4 transition-colors ${
                n.read_at
                  ? 'border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33]'
                  : 'border-blue-300 dark:border-blue-800 bg-blue-50/50 dark:bg-blue-950/30'
              }`}
            >
              <div className="flex items-center justify-between gap-2">
                <span className="text-[11px] font-semibold uppercase tracking-wide text-blue-600 dark:text-blue-400">
                  {n.type.replace('_', ' ')}
                </span>
                <span className="text-xs text-slate-400">
                  {new Date(n.created_at).toLocaleString()}
                </span>
              </div>
              <h2 className="mt-1 text-sm font-bold text-slate-900 dark:text-white">{n.title}</h2>
              <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">{n.body}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
