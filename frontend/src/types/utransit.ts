export type TrackingStatus = 'live' | 'estimated' | 'offline';

export interface StudentProfile {
  student_id_number: string | null;
  department: string | null;
  batch: string | null;
  campus: string;
  gps_contribution_opt_in: boolean;
  trust_score: number;
  total_contributions: number;
}

export interface User {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  avatar_url: string | null;
  status: 'active' | 'suspended' | 'pending';
  is_verified: boolean;
  roles: string[];
  permissions: string[];
  is_admin: boolean;
  last_active_at: string | null;
  student: StudentProfile | null;
}

export interface Stop {
  id: number;
  code: string;
  name: string;
  landmark: string | null;
  latitude: number;
  longitude: number;
  is_campus_stop: boolean;
  is_active: boolean;
  is_demo?: boolean;
  pivot?: {
    stop_order: number;
    direction: 'outbound' | 'return';
    distance_from_start_km: number;
    estimated_minutes_from_start: number;
    average_dwell_seconds: number;
  };
}

export interface RouteItem {
  id: number;
  code: string;
  name: string;
  slug: string;
  origin_name: string;
  destination_name: string;
  color_hex: string;
  distance_km: number;
  estimated_duration_min: number;
  geometry_geojson: {
    type: 'LineString';
    coordinates: [number, number][];
  } | null;
  description: string | null;
  is_active: boolean;
  is_demo?: boolean;
  stops?: Stop[];
  buses?: BusItem[];
  schedules?: ScheduleItem[];
}

export interface ScheduleItem {
  id: number;
  route_id: number;
  bus_id: number | null;
  direction: 'outbound' | 'return';
  departure_time: string;
  arrival_time: string | null;
  days_of_week: string[] | null;
  is_holiday_schedule: boolean;
  is_active: boolean;
  is_demo?: boolean;
  notes: string | null;
  route?: RouteItem;
  bus?: BusItem;
}

export interface LiveBusPosition {
  id: number;
  bus_id: number;
  route_id: number | null;
  trip_id: number | null;
  tracking_status: TrackingStatus;
  latitude: number | null;
  longitude: number | null;
  speed_kmh: number | null;
  heading_deg: number | null;
  confidence_score: number;
  confidence_breakdown: Record<string, unknown> | null;
  active_contributors_count: number;
  next_stop_id: number | null;
  next_stop?: Stop | null;
  next_stop_eta_minutes: number | null;
  destination_eta_minutes: number | null;
  delay_minutes: number;
  eta_confidence: number | null;
  eta_basis: string | null;
  is_stopped: boolean;
  route_deviation_detected: boolean;
  current_location_label: string | null;
  last_gps_at: string | null;
  calculated_at: string | null;
}

export interface BusItem {
  id: number;
  bus_number: string;
  registration_number: string;
  name: string | null;
  bus_type: string;
  capacity: number;
  operational_status: 'active' | 'maintenance' | 'inactive';
  is_demo?: boolean;
  notes: string | null;
  routes?: RouteItem[];
  live_position?: LiveBusPosition | null;
}

export interface AnnouncementItem {
  id: number;
  category: 'notice' | 'schedule_change' | 'emergency' | 'holiday' | 'disruption';
  priority: 'low' | 'normal' | 'high' | 'urgent';
  title: string;
  body: string;
  route_id: number | null;
  route?: RouteItem | null;
  starts_at: string | null;
  expires_at: string | null;
  is_published: boolean;
  is_demo?: boolean;
  created_at: string;
}

export interface ApiEnvelope<T> {
  success: boolean;
  message: string;
  data: T;
  meta?: Record<string, unknown>;
  errors?: Record<string, string[]>;
}
