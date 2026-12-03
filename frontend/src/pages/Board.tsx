import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api, session, useAction, useApi } from '../api';
import { PAYMENT, PROMISE_MIN, STATUS, minutesSince, money, nextStep, waitingFor } from '../format';
import type { Order, Page, Role, Status } from '../types';
import { ErrorNote, PromiseBar, Skeleton, Title, useNow } from '../ui';

const lowerFirst = (s: string) => s.charAt(0).toLowerCase() + s.slice(1);

/** Pasos de caja que necesitan un dato más: se completan en el detalle del pedido. */
function cashierTask(o: Order, role: Role): string | null {
  if (role !== 'ADMIN' && role !== 'CASHIER') return null;
  if (o.status === 'PENDING' && o.payment_method === 'TRANSFER' && o.payment_status === 'PENDING') return 'Registrar pago';
  return o.status === 'READY' && o.type === 'DELIVERY' && !o.driver ? 'Asignar repartidor' : null;
}

function Ticket({ order, now, onDone }: { order: Order; now: number; onDone: () => Promise<void> }) {
  const role = session.user!.role;
  const { busy, error, run } = useAction();
  const step = nextStep(order, role);
  const task = cashierTask(order, role);
  return (
    <article className="ticket">
      <header>
        <Link to={`/pedidos/${order.id}`}>{order.number}</Link>
        <span className="muted">{order.type === 'PICKUP' ? 'Retiro' : `${order.distance_km?.toFixed(1)} km`}</span>
      </header>
      <PromiseBar order={order} now={now} />
      <ul>
        {order.items.map((i, n) => (
          <li key={n}><b className="num">{i.quantity}</b><span>{i.name}{i.options.length > 0 && <small>{i.options.map((o) => o.name).join(', ')}</small>}</span></li>
        ))}
      </ul>
      {order.notes && <p className="notice">{order.notes}</p>}
      {role !== 'KITCHEN' && <p className="ticket-pay"><span>{PAYMENT[order.payment_method]}</span><span className="num">{money(order.total_cents)}</span></p>}
      {step
        ? <button type="button" className="btn wide" disabled={busy} onClick={() => void run(async () => { await api(`/orders/${order.id}/status`, { method: 'POST', body: { status: step.to } }); await onDone(); })}>{step.label}</button>
        : task ? <Link className="btn wide" to={`/pedidos/${order.id}`}>{task}</Link>
        : <p className="muted waiting">{waitingFor(order)}</p>}
      <ErrorNote message={error} />
    </article>
  );
}

export default function Board() {
  const role = session.user!.role;
  const now = useNow();
  const { data, error, reload } = useApi<Page<Order>>('/orders?active=1&per_page=100', 5000);
  const columns: Status[] = role === 'KITCHEN' ? ['CONFIRMED', 'PREPARING', 'READY'] : ['PENDING', 'CONFIRMED', 'PREPARING', 'READY', 'ON_THE_WAY'];
  const [tab, setTab] = useState<Status>(columns[0]);

  // Primero lo que más espera.
  const orders = [...(data?.data ?? [])].filter((o) => columns.includes(o.status)).sort((a, b) => a.created_at.localeCompare(b.created_at));
  const late = orders.filter((o) => minutesSince(o.created_at, now) > PROMISE_MIN);
  const finding = !data ? undefined
    : late.length ? `${late.length === 1 ? 'Un pedido pasa' : `${late.length} pedidos pasan`} de los ${PROMISE_MIN} min prometidos. El más atrasado es ${late[0].number}: ${lowerFirst(waitingFor(late[0]) ?? '')}.`
      : orders.length ? `${orders.length === 1 ? 'Un pedido en curso' : `${orders.length} pedidos en curso`}, todos dentro de los ${PROMISE_MIN} min prometidos.`
        : 'No hay pedidos en curso. Los nuevos aparecen aquí solos.';

  return (
    <>
      <Title note={finding}>Tablero</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error ? <Skeleton rows={6} /> : (
        <>
          <div className="board-tabs" role="group" aria-label="Etapa">
            {columns.map((s) => (
              <button key={s} type="button" aria-pressed={tab === s} onClick={() => setTab(s)}>{STATUS[s]} <span className="num">{orders.filter((o) => o.status === s).length}</span></button>
            ))}
          </div>
          <div className="board" style={{ '--columns': columns.length } as React.CSSProperties}>
            {columns.map((s) => {
              const list = orders.filter((o) => o.status === s);
              return (
                <section key={s} className={tab === s ? 'column shown' : 'column'}>
                  <h2>{STATUS[s]} <span className="num muted">{list.length}</span></h2>
                  {list.map((o) => <Ticket key={o.id} order={o} now={now} onDone={reload} />)}
                  {!list.length && <p className="slot">Sin pedidos</p>}
                </section>
              );
            })}
          </div>
        </>
      )}
    </>
  );
}
