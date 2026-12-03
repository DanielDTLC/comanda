import { Link } from 'react-router-dom';
import { api, useAction, useApi } from '../api';
import { PAYMENT, money, nextStep } from '../format';
import type { Order, Page } from '../types';
import { Empty, ErrorNote, PromiseBar, Skeleton, Title, useNow } from '../ui';

function Delivery({ order, now, onDone }: { order: Order; now: number; onDone: () => Promise<void> }) {
  const { busy, error, run } = useAction();
  const mine = !!order.driver;
  const step = nextStep(order, 'DRIVER');
  const act = (path: string, body = {}) => run(async () => { await api(`/orders/${order.id}/${path}`, { method: 'POST', body }); await onDone(); });
  const place = order.delivery_address;
  return (
    <article className="ticket">
      <header><Link to={`/pedidos/${order.id}`}>{order.number}</Link><span className="num">{order.distance_km?.toFixed(1)} km</span></header>
      <PromiseBar order={order} now={now} />
      {place && <p><strong>{place.line}</strong>{place.reference && <small>{place.reference}</small>}</p>}
      {order.customer && <p>{order.customer.name} {order.customer.phone && <a href={`tel:${order.customer.phone}`}>{order.customer.phone}</a>}</p>}
      <p className="ticket-pay">
        <span>{order.payment_status === 'PAID' ? `Ya pagado con ${PAYMENT[order.payment_method].toLowerCase()}` : 'Cobrar en efectivo'}</span>
        <span className="num">{money(order.total_cents)}</span>
      </p>
      {place && <a href={`https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lng}`} target="_blank" rel="noreferrer">Abrir ruta en el mapa</a>}
      {!mine && <button type="button" className="btn wide" disabled={busy} onClick={() => void act('claim')}>Tomar entrega</button>}
      {step && <button type="button" className="btn primary wide" disabled={busy} onClick={() => void act('status', { status: step.to })}>{step.label}</button>}
      <ErrorNote message={error} />
    </article>
  );
}

export default function Deliveries() {
  const now = useNow();
  const { data, error, reload } = useApi<Page<Order>>('/orders?active=1&per_page=50', 5000);
  const mine = data?.data.filter((o) => o.driver) ?? [];
  const free = data?.data.filter((o) => !o.driver) ?? [];
  const cash = mine.filter((o) => o.payment_status === 'PENDING').reduce((s, o) => s + o.total_cents, 0);
  return (
    <>
      <Title note={data && (cash ? `Debes cobrar ${money(cash)} en efectivo en tus entregas.` : 'No tienes cobros pendientes.')}>Entregas</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error ? <Skeleton /> : (
        <div className="delivery-layout">
          <section><h2>Tus entregas</h2>{mine.map((o) => <Delivery key={o.id} order={o} now={now} onDone={reload} />)}{!mine.length && <Empty>Toma un pedido listo para empezar.</Empty>}</section>
          <section><h2>Listos para salir</h2>{free.map((o) => <Delivery key={o.id} order={o} now={now} onDone={reload} />)}{!free.length && <Empty>Nada por recoger. Cocina avisará aquí.</Empty>}</section>
        </div>
      )}
    </>
  );
}
