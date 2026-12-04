import type { Order, Role, Status } from './types';

const usd = new Intl.NumberFormat('es-EC', { style: 'currency', currency: 'USD' });
const tz = 'America/Guayaquil';
const timeFmt = new Intl.DateTimeFormat('es-EC', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz });
const dateFmt = new Intl.DateTimeFormat('es-EC', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz });

export const money = (cents: number) => usd.format(cents / 100);
export const time = (iso: string) => timeFmt.format(new Date(iso));
export const dateTime = (iso: string) => dateFmt.format(new Date(iso));
/** AAAA-MM-DD en la hora local del negocio. */
export const localDate = (daysAgo = 0) => new Intl.DateTimeFormat('en-CA', { timeZone: tz }).format(Date.now() - daysAgo * 864e5);
/** "12,50" o "12.50" a centavos; null si no es un monto. */
export const toCents = (text: string) => {
  const clean = text.trim().replace(',', '.');
  return /^\d+(\.\d{1,2})?$/.test(clean) ? Math.round(Number(clean) * 100) : null;
};

/** Minutos prometidos al cliente desde que pide hasta que recibe (RN-12). */
export const PROMISE_MIN = 45;
export const minutesSince = (iso: string, until: number = Date.now()) => Math.max(0, Math.floor((until - Date.parse(iso)) / 60000));

/** 95 -> "1 h 35 min". Pasado un día basta con los días y las horas. */
export const duration = (min: number) =>
  (min < 60 ? `${min} min` : min < 1440 ? `${Math.floor(min / 60)} h ${min % 60} min` : `${Math.floor(min / 1440)} d ${Math.floor((min % 1440) / 60)} h`).replace(/ 0 (min|h)$/, '');
/** El número que se canta en la cocina: PED-000014 -> 14 */
export const shortNumber = (number: string) => number.replace(/^\D*0*/, '');

export const STATUS: Record<Status, string> = {
  PENDING: 'Por confirmar', CONFIRMED: 'Por preparar', PREPARING: 'En cocina', READY: 'Listos', ON_THE_WAY: 'En camino',
  DELIVERED: 'Entregado', CANCELLED: 'Cancelado', REJECTED: 'Rechazado',
};
export const PAYMENT = { CASH: 'Efectivo', CARD: 'Tarjeta', TRANSFER: 'Transferencia' } as const;
export const PAYMENT_STATUS = { PENDING: 'Por cobrar', PAID: 'Pagado', REFUND_PENDING: 'Por reembolsar', REFUNDED: 'Reembolsado', VOIDED: 'Sin cobro' } as const;
export const INVOICE = { PENDING: 'Por enviar', SIGNED: 'Firmada, sin enviar', RECEIVED: 'En el SRI', AUTHORIZED: 'Autorizada', REJECTED: 'Rechazada' } as const;
export const ROLE: Record<Role, string> = {
  ADMIN: 'Administración', CASHIER: 'Caja', KITCHEN: 'Cocina', DRIVER: 'Reparto', AUDITOR: 'Auditoría', CUSTOMER: 'Cliente',
};

export const isFinal = (s: Status) => s === 'DELIVERED' || s === 'CANCELLED' || s === 'REJECTED';

/** Siguiente paso que este rol puede dar. El backend vuelve a comprobarlo: esto solo decide qué botón mostrar. */
export function nextStep(order: Order, role: Role): { to: Status; label: string } | null {
  const can = (...roles: Role[]) => role === 'ADMIN' || roles.includes(role);
  const unpaid = order.payment_method !== 'CASH' && order.payment_status !== 'PAID';
  switch (order.status) {
    case 'PENDING':
      return can('CASHIER') && !unpaid ? { to: 'CONFIRMED', label: 'Confirmar' } : null;
    case 'CONFIRMED':
      return can('KITCHEN') ? { to: 'PREPARING', label: 'Empezar a preparar' } : null;
    case 'PREPARING':
      return can('KITCHEN') ? { to: 'READY', label: 'Marcar listo' } : null;
    case 'READY':
      if (order.type === 'PICKUP') return can('CASHIER') ? { to: 'DELIVERED', label: 'Entregar al cliente' } : null;
      return can('DRIVER') && order.driver ? { to: 'ON_THE_WAY', label: 'Salir a entregar' } : null;
    case 'ON_THE_WAY':
      return can('DRIVER') ? { to: 'DELIVERED', label: 'Marcar entregado' } : null;
    default:
      return null;
  }
}

/** A quién se espera cuando este usuario no puede avanzar el pedido. */
export function waitingFor(order: Order): string | null {
  if (order.status === 'PENDING') return order.payment_method !== 'CASH' && order.payment_status !== 'PAID' ? 'Espera el pago' : 'Espera a caja';
  if (order.status === 'CONFIRMED' || order.status === 'PREPARING') return 'Espera a cocina';
  if (order.status === 'READY') return order.type === 'PICKUP' ? 'Espera al cliente' : order.driver ? `Sale con ${order.driver.name}` : 'Espera repartidor';
  if (order.status === 'ON_THE_WAY') return order.driver ? `Lo lleva ${order.driver.name}` : null;
  return null;
}

export function canCancel(order: Order, role: Role): boolean {
  if (isFinal(order.status)) return false;
  if (role === 'ADMIN') return true;
  if (order.status === 'PENDING') return role === 'CUSTOMER' || role === 'CASHIER';
  return order.status === 'CONFIRMED' && role === 'CASHIER';
}
