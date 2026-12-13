import Link from 'next/link';
import { Map, Radio, Route as RouteIcon, ShieldCheck, Clock, Users, Lock } from 'lucide-react';

export default function HomePage() {
  return (
    <div className="bg-[#F5F7FB] dark:bg-[#07111F]">
      {/* Hero */}
      <section className="relative overflow-hidden bg-[#102A43] text-white">
        <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-24">
          <div className="max-w-3xl">
            <div className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-teal-300 border border-white/15">
              <span className="h-2 w-2 rounded-full bg-teal-400" />
              Daffodil International University (DIU) • Passenger-Powered GPS
            </div>
            <h1 className="mt-5 text-4xl font-bold tracking-tight sm:text-5xl">
              Your Campus. Your Bus. <span className="text-teal-300">Live.</span>
            </h1>
            <p className="mt-4 text-base sm:text-lg text-slate-300 leading-relaxed">
              UTransit brings real-time university bus visibility to DIU students, teachers, and staff.
              Find the nearest bus, check honest arrival estimates, and optionally contribute verified
              GPS while you ride—without ever exposing your personal location.
            </p>
            <div className="mt-8 flex flex-wrap gap-3">
              <Link
                href="/map"
                className="inline-flex items-center gap-2 rounded-xl bg-[#2563EB] px-5 py-3 text-sm font-semibold text-white hover:bg-blue-500 transition-colors shadow-sm"
              >
                <Map className="h-4 w-4" />
                Open Live Bus Map
              </Link>
              <Link
                href="/contribute"
                className="inline-flex items-center gap-2 rounded-xl bg-teal-600 px-5 py-3 text-sm font-semibold text-white hover:bg-teal-500 transition-colors shadow-sm"
              >
                <Radio className="h-4 w-4" />
                Share My Bus Location
              </Link>
              <Link
                href="/routes"
                className="inline-flex items-center gap-2 rounded-xl border border-white/20 bg-white/5 px-5 py-3 text-sm font-semibold text-white hover:bg-white/10 transition-colors"
              >
                <RouteIcon className="h-4 w-4" />
                Explore Routes
              </Link>
            </div>
          </div>
        </div>
      </section>

      {/* Core pillars */}
      <section className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
        <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-6">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400">
              <Users className="h-5 w-5" />
            </div>
            <h2 className="mt-4 text-base font-bold text-slate-900 dark:text-white">
              Verified Passenger Crowdsourcing
            </h2>
            <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
              Multiple independent student GPS reports are validated against route geometry, speed,
              heading, and accuracy before updating a bus&apos;s live status.
            </p>
          </div>

          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-6">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-50 dark:bg-teal-950/60 text-teal-600 dark:text-teal-400">
              <Clock className="h-5 w-5" />
            </div>
            <h2 className="mt-4 text-base font-bold text-slate-900 dark:text-white">
              Transparent Live vs Estimated Status
            </h2>
            <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
              Every bus clearly indicates whether its position is verified LIVE GPS, schedule-aware
              ESTIMATED, or OFFLINE—never presenting estimates as live tracking.
            </p>
          </div>

          <div className="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#0F1E33] p-6">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 dark:bg-slate-800 text-[#102A43] dark:text-slate-200">
              <Lock className="h-5 w-5" />
            </div>
            <h2 className="mt-4 text-base font-bold text-slate-900 dark:text-white">
              Privacy-First by Architecture
            </h2>
            <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
              Individual student coordinates are never shared publicly. Only aggregated, route-snapped
              bus positions are broadcast, and sharing stops anytime you tap Stop.
            </p>
          </div>
        </div>
      </section>
    </div>
  );
}
