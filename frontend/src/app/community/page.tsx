'use client';

import React, { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { MessageSquare, Flag, PackageSearch, Send, Lock } from 'lucide-react';
import { useAuth } from '@/context/AuthContext';
import { useToast } from '@/context/ToastContext';
import { apiRequest, ApiError } from '@/lib/api';
import { EmptyState } from '@/components/ui/Feedback';
import type { BusItem, RouteItem } from '@/types/utransit';

type Tab = 'chat' | 'reports' | 'lostfound';

interface ConversationRow {
  id: number;
  type: 'bus' | 'route';
  title: string;
  is_locked: boolean;
}

interface ChatMsg {
  id: number;
  body: string;
  created_at: string;
  user: { id: number; name: string; is_online: boolean };
  reactions: Record<string, number>;
}

interface ReportRow {
  id: number;
  category: string;
  severity: string;
  title: string;
  description: string;
  status: string;
  created_at: string;
  user?: { name: string };
  bus?: { bus_number: string } | null;
}

interface LostFoundRow {
  id: number;
  type: 'lost' | 'found';
  item_name: string;
  description: string;
  contact_info: string | null;
  status: string;
  created_at: string;
  user?: { name: string };
  bus?: { bus_number: string } | null;
}

export default function CommunityPage() {
  const { user, loading: authLoading } = useAuth();
  const { pushToast } = useToast();
  const [tab, setTab] = useState<Tab>('chat');

  const [conversations, setConversations] = useState<ConversationRow[]>([]);
  const [activeConvId, setActiveConvId] = useState<number | null>(null);
  const [messages, setMessages] = useState<ChatMsg[]>([]);
  const [draft, setDraft] = useState('');

  const [reports, setReports] = useState<ReportRow[]>([]);
  const [lostFound, setLostFound] = useState<LostFoundRow[]>([]);
  const [buses, setBuses] = useState<BusItem[]>([]);
  const [routes, setRoutes] = useState<RouteItem[]>([]);

  const [reportForm, setReportForm] = useState({
    bus_id: '',
    category: 'delay',
    severity: 'medium',
    title: '',
    description: '',
  });

  const [lfForm, setLfForm] = useState({
    type: 'lost',
    bus_id: '',
    item_name: '',
    description: '',
    contact_info: '',
  });

  const loadBase = useCallback(async () => {
    if (!user) return;
    const [convRes, repRes, lfRes, busRes, rtRes] = await Promise.all([
      apiRequest<ConversationRow[]>('/conversations'),
      apiRequest<ReportRow[]>('/reports'),
      apiRequest<LostFoundRow[]>('/lost-found'),
      apiRequest<BusItem[]>('/buses'),
      apiRequest<RouteItem[]>('/routes'),
    ]);
    setConversations(convRes.data);
    if (!activeConvId && convRes.data[0]) {
      setActiveConvId(convRes.data[0].id);
    }
    setReports(repRes.data);
    setLostFound(lfRes.data);
    setBuses(busRes.data);
    setRoutes(rtRes.data);
  }, [user, activeConvId]);

  const loadMessages = useCallback(async (convId: number) => {
    const res = await apiRequest<{ messages: ChatMsg[] }>(`/conversations/${convId}/messages`);
    setMessages(res.data.messages);
  }, []);

  useEffect(() => {
    if (!authLoading && user) {
      loadBase();
    }
  }, [authLoading, user, loadBase]);

  useEffect(() => {
    if (!activeConvId || !user) return;
    loadMessages(activeConvId);
    const interval = setInterval(() => loadMessages(activeConvId), 8000);
    return () => clearInterval(interval);
  }, [activeConvId, user, loadMessages]);

  const handleSend = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeConvId || !draft.trim()) return;
    try {
      await apiRequest(`/conversations/${activeConvId}/messages`, {
        method: 'POST',
        body: JSON.stringify({ body: draft }),
      });
      setDraft('');
      loadMessages(activeConvId);
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Failed to send message' });
    }
  };

  const handleReact = async (messageId: number, emoji: string) => {
    await apiRequest(`/messages/${messageId}/react`, {
      method: 'POST',
      body: JSON.stringify({ emoji }),
    });
    if (activeConvId) loadMessages(activeConvId);
  };

  const handleSubmitReport = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/reports', {
        method: 'POST',
        body: JSON.stringify({
          ...reportForm,
          bus_id: reportForm.bus_id ? Number(reportForm.bus_id) : null,
        }),
      });
      pushToast({ kind: 'success', title: 'Passenger report submitted' });
      setReportForm({ bus_id: '', category: 'delay', severity: 'medium', title: '', description: '' });
      loadBase();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Could not submit report' });
    }
  };

  const handleSubmitLostFound = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/lost-found', {
        method: 'POST',
        body: JSON.stringify({
          ...lfForm,
          bus_id: lfForm.bus_id ? Number(lfForm.bus_id) : null,
        }),
      });
      pushToast({ kind: 'success', title: 'Lost & Found post published' });
      setLfForm({ type: 'lost', bus_id: '', item_name: '', description: '', contact_info: '' });
      loadBase();
    } catch (err) {
      pushToast({ kind: 'error', title: err instanceof ApiError ? err.message : 'Could not publish item' });
    }
  };

  if (!authLoading && !user) {
    return (
      <div className="mx-auto max-w-lg px-4 py-16">
        <EmptyState
          icon={<MessageSquare className="h-6 w-6" />}
          title="Sign in to Join DIU Transit Community"
          description="Chat in bus and route rooms, report crowding or delays, and post lost & found items."
          action={<Link href="/login" className="rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white">Sign in</Link>}
        />
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8 space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-slate-900 dark:text-white">DIU Passenger Community</h1>
        <p className="text-sm text-slate-500 dark:text-slate-400">
          Real-time bus &amp; route rooms, passenger incident reports, and campus lost &amp; found.
        </p>
      </div>

      <div className="flex gap-2 border-b border-slate-200 dark:border-slate-800 pb-3">
        {[
          { id: 'chat' as const, label: 'Bus & Route Chat', icon: MessageSquare },
          { id: 'reports' as const, label: `Passenger Reports (${reports.length})`, icon: Flag },
          { id: 'lostfound' as const, label: `Lost & Found (${lostFound.length})`, icon: PackageSearch },
        ].map((t) => {
          const Icon = t.icon;
          return (
            <button
              key={t.id}
              onClick={() => setTab(t.id)}
              className={`inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold transition-colors ${
                tab === t.id
                  ? 'bg-[#102A43] dark:bg-blue-600 text-white'
                  : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
              }`}
            >
              <Icon className="h-4 w-4" /> {t.label}
            </button>
          );
        })}
      </div>

      {/* CHAT */}
      {tab === 'chat' && (
        <div className="grid grid-cols-1 lg:grid-cols-4 gap-5 min-h-[520px]">
          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-3 space-y-1 max-h-[520px] overflow-y-auto">
            <p className="px-2 py-1 text-xs font-semibold uppercase text-slate-400">Rooms</p>
            {conversations.map((c) => (
              <button
                key={c.id}
                onClick={() => setActiveConvId(c.id)}
                className={`w-full text-left rounded-xl px-3 py-2.5 text-sm font-medium flex items-center justify-between transition-colors ${
                  activeConvId === c.id
                    ? 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300'
                    : 'hover:bg-slate-50 dark:hover:bg-slate-800'
                }`}
              >
                <span className="truncate">{c.title}</span>
                {c.is_locked && <Lock className="h-3.5 w-3.5 text-slate-400 shrink-0" />}
              </button>
            ))}
          </div>

          <div className="lg:col-span-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] flex flex-col h-[520px]">
            <div className="flex-1 overflow-y-auto p-4 space-y-3">
              {messages.length === 0 ? (
                <p className="text-center text-sm text-slate-500 py-12">
                  No messages yet. Share a quick update about this bus or route.
                </p>
              ) : (
                messages.map((m) => (
                  <div key={m.id} className="rounded-xl bg-slate-50 dark:bg-[#0B192C] p-3.5">
                    <div className="flex items-center justify-between text-xs">
                      <span className="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <span className={`h-2 w-2 rounded-full ${m.user.is_online ? 'bg-teal-500' : 'bg-slate-400'}`} />
                        {m.user.name}
                      </span>
                      <span className="text-slate-400">{new Date(m.created_at).toLocaleTimeString()}</span>
                    </div>
                    <p className="mt-1.5 text-sm text-slate-700 dark:text-slate-200">{m.body}</p>
                    <div className="mt-2 flex items-center gap-1.5">
                      {['👍', '🚌', '⏱️'].map((emoji) => (
                        <button
                          key={emoji}
                          onClick={() => handleReact(m.id, emoji)}
                          className="rounded-lg border border-slate-200 dark:border-slate-700 px-2 py-0.5 text-xs hover:bg-slate-100 dark:hover:bg-slate-800"
                        >
                          {emoji} {m.reactions[emoji] || ''}
                        </button>
                      ))}
                    </div>
                  </div>
                ))
              )}
            </div>

            <form onSubmit={handleSend} className="border-t border-slate-200 dark:border-slate-800 p-3 flex gap-2">
              <input
                value={draft}
                onChange={(e) => setDraft(e.target.value)}
                placeholder="Write a live update for fellow passengers..."
                className="flex-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3.5 py-2 text-sm"
              />
              <button
                type="submit"
                className="inline-flex items-center gap-1.5 rounded-xl bg-[#2563EB] px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
              >
                <Send className="h-4 w-4" /> Send
              </button>
            </form>
          </div>
        </div>
      )}

      {/* PASSENGER REPORTS */}
      {tab === 'reports' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form onSubmit={handleSubmitReport} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit">
            <h2 className="text-base font-bold">Submit Passenger Report</h2>
            <select value={reportForm.bus_id} onChange={(e) => setReportForm({ ...reportForm, bus_id: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
              <option value="">Select Bus (optional)</option>
              {buses.map((b) => <option key={b.id} value={b.id}>{b.bus_number}</option>)}
            </select>
            <div className="grid grid-cols-2 gap-2">
              <select value={reportForm.category} onChange={(e) => setReportForm({ ...reportForm, category: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
                <option value="delay">Delay</option>
                <option value="crowding">Crowding</option>
                <option value="breakdown">Breakdown</option>
                <option value="safety">Safety</option>
                <option value="route_deviation">Route Deviation</option>
                <option value="other">Other</option>
              </select>
              <select value={reportForm.severity} onChange={(e) => setReportForm({ ...reportForm, severity: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
                <option value="low">Low</option>
                <option value="medium">Medium</option>
                <option value="high">High</option>
                <option value="critical">Critical</option>
              </select>
            </div>
            <input required placeholder="Short title" value={reportForm.title} onChange={(e) => setReportForm({ ...reportForm, title: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <textarea required rows={3} placeholder="Describe what happened..." value={reportForm.description} onChange={(e) => setReportForm({ ...reportForm, description: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <button type="submit" className="w-full rounded-xl bg-[#2563EB] py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
              Submit Report
            </button>
          </form>

          <div className="lg:col-span-2 space-y-3">
            {reports.map((r) => (
              <div key={r.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4">
                <div className="flex items-center justify-between text-xs">
                  <span className="font-semibold uppercase text-blue-600">{r.category} • {r.severity}</span>
                  <span className="rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 font-medium">{r.status}</span>
                </div>
                <h3 className="mt-1 font-bold text-slate-900 dark:text-white">{r.title}</h3>
                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">{r.description}</p>
                <p className="mt-2 text-[11px] text-slate-400">
                  {r.bus ? `Bus ${r.bus.bus_number} • ` : ''}Reported by {r.user?.name || 'Passenger'}
                </p>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* LOST & FOUND */}
      {tab === 'lostfound' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <form onSubmit={handleSubmitLostFound} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-5 space-y-3 h-fit">
            <h2 className="text-base font-bold">Post Lost or Found Item</h2>
            <div className="grid grid-cols-2 gap-2">
              <select value={lfForm.type} onChange={(e) => setLfForm({ ...lfForm, type: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
                <option value="lost">Lost Item</option>
                <option value="found">Found Item</option>
              </select>
              <select value={lfForm.bus_id} onChange={(e) => setLfForm({ ...lfForm, bus_id: e.target.value })} className="rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm">
                <option value="">Bus (optional)</option>
                {buses.map((b) => <option key={b.id} value={b.id}>{b.bus_number}</option>)}
              </select>
            </div>
            <input required placeholder="Item Name (e.g. Blue Backpack, ID Card)" value={lfForm.item_name} onChange={(e) => setLfForm({ ...lfForm, item_name: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <textarea required rows={3} placeholder="Details, seat area, time..." value={lfForm.description} onChange={(e) => setLfForm({ ...lfForm, description: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <input placeholder="Contact info (e.g. DIU Transport Desk / email)" value={lfForm.contact_info} onChange={(e) => setLfForm({ ...lfForm, contact_info: e.target.value })} className="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-[#0B192C] px-3 py-2 text-sm" />
            <button type="submit" className="w-full rounded-xl bg-teal-600 py-2.5 text-sm font-semibold text-white hover:bg-teal-700">
              Publish Listing
            </button>
          </form>

          <div className="lg:col-span-2 space-y-3">
            {lostFound.map((item) => (
              <div key={item.id} className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-4">
                <div className="flex items-center justify-between text-xs">
                  <span className={`rounded-full px-2.5 py-0.5 font-semibold uppercase ${item.type === 'found' ? 'bg-teal-50 text-teal-700 dark:bg-teal-950/60 dark:text-teal-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300'}`}>
                    {item.type}
                  </span>
                  <span className="text-slate-400">{item.status}</span>
                </div>
                <h3 className="mt-1.5 font-bold text-slate-900 dark:text-white">{item.item_name}</h3>
                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">{item.description}</p>
                {item.contact_info && (
                  <p className="mt-2 text-xs font-medium text-blue-600 dark:text-blue-400">Contact: {item.contact_info}</p>
                )}
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
