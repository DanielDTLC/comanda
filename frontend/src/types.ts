export type Role = 'ADMIN' | 'CASHIER' | 'KITCHEN' | 'DRIVER' | 'AUDITOR' | 'CUSTOMER';
export type Status = 'PENDING' | 'CONFIRMED' | 'PREPARING' | 'READY' | 'ON_THE_WAY' | 'DELIVERED' | 'CANCELLED' | 'REJECTED';

export type User = { id: number; name: string; email: string; phone: string | null; role: Role; branch_id: number | null };
export type Branch = { id: number; name: string; address: string; opens_at: string; closes_at: string; is_open: boolean; is_active?: boolean; delivery_radius_km: number };
export type Address = { id: number; label: string; line: string; reference: string | null; lat: number; lng: number };
export type Option = { id: number; name: string; price_cents: number };
export type Product = { id: number; name: string; description: string | null; price_cents: number; image_url: string | null; options: Option[]; available: boolean };
export type Category = { id: number; name: string; products: Product[] };

export type Totals = { distance_km: number | null; subtotal_cents: number; discount_cents: number; delivery_fee_cents: number; tax_cents: number; total_cents: number };

export type Billing = { id_type: '04' | '05' | '06'; id_number: string; name: string; address?: string | null; email?: string | null };
export type Invoice = {
  number: string;
  mode: 'demo' | 'pruebas' | 'produccion';
  status: 'PENDING' | 'SIGNED' | 'RECEIVED' | 'AUTHORIZED' | 'REJECTED';
  access_key: string | null;
  message: string | null;
  issued_at: string;
  authorized_at: string | null;
};
export type Health = { demo: boolean; cards: boolean; payphone: boolean };

export type Order = Totals & {
  id: string;
  number: string;
  branch_id: number;
  type: 'DELIVERY' | 'PICKUP';
  status: Status;
  status_label: string;
  payment_method: 'CASH' | 'CARD' | 'TRANSFER';
  payment_status: 'PENDING' | 'PAID' | 'REFUND_PENDING' | 'REFUNDED' | 'VOIDED';
  customer: { name: string; phone: string | null } | null;
  driver?: { id: number; name: string; phone: string | null } | null;
  delivery_address: { label: string; line: string; reference: string | null; lat: number; lng: number } | null;
  notes: string | null;
  billing: Billing | null;
  invoice?: Invoice | null;
  items: { product_id: number; name: string; quantity: number; unit_price_cents: number; total_cents: number; options: Option[] }[];
  history?: { from_status: Status | null; to_status: Status; reason: string | null; created_at: string }[];
  expires_at: string | null;
  delivered_at: string | null;
  created_at: string;
};

export type Page<T> = { data: T[]; next_cursor?: string | null; meta?: { next_cursor: string | null } };
