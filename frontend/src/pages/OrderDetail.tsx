import { useState, type FormEvent } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { api, openFile, session, useAction, useApi } from '../api';
import { INVOICE, PAYMENT, PAYMENT_STATUS, STATUS, canCancel, dateTime, duration, isFinal, minutesSince, money, nextStep, time, waitingFor } from '../format';
import type { Health, Order, Status } from '../types';
import { Dish, ErrorNote, Field, Icon, PromiseBar, Skeleton, Title, useNow, usePhotos, type IconName } from '../ui';
import { TotalsList } from './Menu';

const STEP_LABEL: Record<Status, string> = { ...STATUS, PENDING: 'Recibido', CONFIRMED: 'Confirmado', PREPARING: 'En preparación', READY: 'Listo' };

const STEP_ICON: Record<Status, IconName> = { PENDING: 'order', CONFIRMED: 'check', PREPARING: 'fire', READY: 'bag', ON_THE_WAY: 'moto', DELIVERED: 'home', CANCELLED: 'order', REJECTED: 'order' };
/** Lo que le importa a quien espera su comida */
const HEADLINE: Record<Status, string> = {
  PENDING: 'Recibimos tu pedido', CONFIRMED: 'Tu pedido está confirmado', PREPARING: 'Tu comida está en el fuego', READY: 'Tu pedido está listo',
  ON_THE_WAY: 'Tu pedido va en camino', DELIVERED: '¡Buen provecho!', CANCELLED: 'Pedido cancelado', REJECTED: 'Pedido rechazado',
};

/** Con qué volvió el cliente desde la página de PayPhone */
const CARD_RESULT: Record<string, string> = {
  aprobado: 'Pago aprobado. La sucursal ya puede confirmar tu pedido.',
  rechazado: 'El pago no se aprobó y no se hizo ningún cobro. Puedes intentarlo de nuevo.',
  cancelado: 'No se completó el pago. Si llegaste a pagar, PayPhone devuelve el dinero.',
  verificando: 'Estamos verificando tu pago con PayPhone. Esta página se actualiza sola.',
};

export default function OrderDetail() {
  const [search] = useSearchParams();
  const { id } = useParams();
  const role = session.user!.role;
  const now = useNow();
  const photos = usePhotos();
  const { data, error, reload, setData } = useApi<{ data: Order }>(`/orders/${id}`, 5000);
  const { busy, error: actionError, run } = useAction();
  const [cancelling, setCancelling] = useState(false);
  const health = useApi<Health>(role === 'CUSTOMER' ? '/health' : null);
  const order = data?.data;
  const assignable = order?.status === 'READY' && order.type === 'DELIVERY' && !order.driver && (role === 'ADMIN' || role === 'CASHIER');
  const drivers = useApi<{ data: { id: number; name: string; active_deliveries: number }[] }>(assignable ? `/orders/${id}/drivers` : null);

  if (!order) return error ? <ErrorNote message={error} retry={reload} /> : <Skeleton rows={8} />;

  const post = (action: string, body?: object) => run(async () => {
    setData(await api<{ data: Order }>(`/orders/${id}/${action}`, { method: 'POST', body: body ?? {} }));
    setCancelling(false);
  });
  const form = (action: string) => (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    void post(action, Object.fromEntries(new FormData(e.currentTarget)));
  };

  const route: Status[] = order.type === 'DELIVERY'
    ? ['PENDING', 'CONFIRMED', 'PREPARING', 'READY', 'ON_THE_WAY', 'DELIVERED']
    : ['PENDING', 'CONFIRMED', 'PREPARING', 'READY', 'DELIVERED'];
  const history = order.history ?? [];
  const stopped = order.status === 'CANCELLED' || order.status === 'REJECTED';
  const steps = stopped ? history.map((h) => h.to_status) : route;
  const step = nextStep(order, role);
  const cardPending = order.payment_method === 'CARD' && order.payment_status === 'PENDING' && order.status === 'PENDING';
  const transferPending = order.payment_method === 'TRANSFER' && order.payment_status === 'PENDING' && order.status === 'PENDING';
  const place = order.delivery_address;

  return (
    <>
      <Title
        note={`${role === 'CUSTOMER' ? `${order.number}, ` : ''}${dateTime(order.created_at)}. ${isFinal(order.status) ? order.status_label : (waitingFor(order) ?? order.status_label)}.`}
        action={step && <button type="button" className="btn primary" disabled={busy} onClick={() => void post('status', { status: step.to })}>{step.label}</button>}
      >
        {role === 'CUSTOMER' ? HEADLINE[order.status] : order.number}
      </Title>
      <ErrorNote message={actionError} />
      {CARD_RESULT[search.get('pago') ?? ''] && (cardPending || search.get('pago') === 'aprobado') && <p className="notice card-result" role="status">{CARD_RESULT[search.get('pago')!]}</p>}
      <section className="paper track">
        <h2 className="sr">Recorrido</h2>
        <ol className="route" style={{ '--steps': steps.length } as React.CSSProperties}>
          {steps.map((s, i) => {
            const entry = history.find((h) => h.to_status === s);
            const next = history[history.findIndex((h) => h.to_status === s) + 1];
            const current = order.status === s;
            return (
              <li key={`${s}${i}`} className={entry ? (current ? 'current' : 'done') : ''} aria-current={current ? 'step' : undefined}>
                <i><Icon name={STEP_ICON[s]} size={22} /></i>
                <span>
                  <strong>{STEP_LABEL[s]}</strong>
                  <small className="num">{entry ? time(entry.created_at) : 'Falta'}{entry && next && `, ${duration(minutesSince(entry.created_at, Date.parse(next.created_at)))}`}</small>
                  {entry?.reason && <small>{entry.reason}</small>}
                </span>
              </li>
            );
          })}
        </ol>
        {!stopped && <PromiseBar order={order} now={now} />}
      </section>
      <div className="detail-layout">
        <div className="stack">
          {(cardPending || transferPending || assignable || order.payment_status === 'REFUND_PENDING' || canCancel(order, role)) && (
            <section className="panel">
              <h2>Acciones</h2>
              {cardPending && order.expires_at && <p className="note">El pago con tarjeta vence a las {time(order.expires_at)}. Si no llega, el pedido se cancela solo.</p>}
              {cardPending && role === 'CUSTOMER' && health.data?.payphone && (
                <button
                  type="button" className="btn primary" disabled={busy}
                  onClick={() => void run(async () => window.location.assign((await api<{ url: string }>(`/orders/${id}/pay`, { method: 'POST' })).url))}
                >
                  Pagar {money(order.total_cents)} con PayPhone
                </button>
              )}
              {cardPending && role === 'CUSTOMER' && health.data?.demo && !health.data.payphone && (
                <button type="button" className="btn" disabled={busy} onClick={() => void post('simulate-payment')}>Simular pago aprobado</button>
              )}
              {transferPending && (role === 'CASHIER' || role === 'ADMIN'
                ? (
                  <form className="joined" onSubmit={form('transfer')}>
                    <Field label="Número de comprobante"><input name="reference" required maxLength={100} /></Field>
                    <button className="btn" disabled={busy}>Registrar pago</button>
                  </form>
                )
                : role === 'CUSTOMER' && <p className="note">Transfiere {money(order.total_cents)} y envía el comprobante a la sucursal para que confirme el pedido.</p>)}
              {assignable && (
                <form className="joined" onSubmit={form('assign')}>
                  <Field label="Repartidor">
                    <select name="driver_id" required>
                      {drivers.data?.data.map((d) => <option key={d.id} value={d.id}>{d.name}, {d.active_deliveries} en curso</option>)}
                    </select>
                  </Field>
                  <button className="btn" disabled={busy || !drivers.data?.data.length}>Asignar</button>
                </form>
              )}
              {order.payment_status === 'REFUND_PENDING' && (role === 'ADMIN'
                ? <button type="button" className="btn" disabled={busy} onClick={() => void post('refund')}>Marcar reembolso hecho</button>
                : <p className="note">El reembolso de {money(order.total_cents)} está pendiente.</p>)}
              {canCancel(order, role) && (cancelling
                ? (
                  <form className="joined" onSubmit={form('status')}>
                    <input type="hidden" name="status" value="CANCELLED" />
                    <Field label="Motivo de la cancelación"><input name="reason" required maxLength={255} autoFocus /></Field>
                    <button className="btn danger" disabled={busy}>Cancelar {order.number}</button>
                    <button type="button" className="link" onClick={() => setCancelling(false)}>Volver</button>
                  </form>
                )
                : <button type="button" className="link danger" onClick={() => setCancelling(true)}>Cancelar pedido</button>)}
            </section>
          )}
          {(order.customer || place) && (
            <section className="panel">
              <h2>{order.type === 'DELIVERY' ? 'Entrega' : 'Retiro en local'}</h2>
              {order.customer && <p><strong>{order.customer.name}</strong>{order.customer.phone && role !== 'CUSTOMER' && <> <a href={`tel:${order.customer.phone}`}>{order.customer.phone}</a></>}</p>}
              {place && <p>{place.line}{place.reference && <><br /><span className="muted">{place.reference}</span></>}</p>}
              {place && role !== 'CUSTOMER' && <a href={`https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lng}`} target="_blank" rel="noreferrer">Abrir ruta en el mapa</a>}
              {order.driver && <p className="muted">Repartidor: {order.driver.name}</p>}
            </section>
          )}
        </div>

        <div className="stack">
          <section className="paper receipt">
            <h2>Comanda</h2>
            <ul className="lines">
              {order.items.map((i, n) => (
                <li key={n}>
                  <Dish src={photos?.get(i.product_id)} name={i.name} /><div><strong>{i.quantity} × {i.name}</strong>{i.options.length > 0 && <small>{i.options.map((o) => o.name).join(', ')}</small>}</div>
                  <span className="num">{money(i.total_cents)}</span>
                </li>
              ))}
            </ul>
            {order.notes && <p className="notice">{order.notes}</p>}
            <TotalsList totals={order} />
            <p className="note">{PAYMENT[order.payment_method]}: {PAYMENT_STATUS[order.payment_status].toLowerCase()}</p>
          </section>
          {order.status === 'DELIVERED' && order.invoice && (
            <section className="panel">
              <h2>Factura {order.invoice.number}</h2>
              <p><span className={order.invoice.status === 'AUTHORIZED' ? 'pill good' : order.invoice.status === 'REJECTED' ? 'pill bad' : 'pill'}>{INVOICE[order.invoice.status]}</span></p>
              <p className="muted">{order.billing ? `${order.billing.name}, ${order.billing.id_number}` : 'Consumidor final'}</p>
              {order.invoice.message && role !== 'CUSTOMER' && <p className="note">{order.invoice.message}</p>}
              {order.invoice.access_key && (
                <div className="actions">
                  <button type="button" className="btn" disabled={busy} onClick={() => void run(() => openFile(`/orders/${id}/invoice`))}>Ver factura</button>
                  <button type="button" className="link" disabled={busy} onClick={() => void run(() => openFile(`/orders/${id}/invoice`, `Factura-${order.invoice!.number}.pdf`))}>Descargar PDF</button>
                  <button type="button" className="link" disabled={busy} onClick={() => void run(() => openFile(`/orders/${id}/invoice?format=xml`, `${order.invoice!.access_key}.xml`))}>Descargar XML</button>
                </div>
              )}
            </section>
          )}
        </div>
      </div>
    </>
  );
}
