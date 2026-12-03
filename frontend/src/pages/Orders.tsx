import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api, session, useAction, useApi } from '../api';
import { PAYMENT, PAYMENT_STATUS, dateTime, isFinal, money } from '../format';
import type { Order, Page } from '../types';
import { Empty, ErrorNote, Skeleton, Title } from '../ui';

const statusTone = (o: Order) => (o.status === 'DELIVERED' ? 'pill good' : o.status === 'CANCELLED' || o.status === 'REJECTED' ? 'pill bad' : 'pill');

export default function Orders() {
  const customer = session.user!.role === 'CUSTOMER';
  const [status, setStatus] = useState('');
  const { data, error, reload, setData } = useApi<Page<Order>>(`/orders?per_page=20${status && `&status=${status}`}`);
  const more = useAction();
  const cursor = data?.meta?.next_cursor;

  const loadMore = () => more.run(async () => {
    const next = await api<Page<Order>>(`/orders?per_page=20${status && `&status=${status}`}&cursor=${cursor}`);
    setData((prev) => ({ ...next, data: [...(prev?.data ?? []), ...next.data] }));
  });

  return (
    <>
      <Title
        note={customer ? 'Abre un pedido para seguirlo paso a paso.' : undefined}
        action={
          <select aria-label="Filtrar por estado" value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Todos los estados</option>
            <option value="PENDING">Pendiente</option><option value="CONFIRMED">Confirmado</option><option value="PREPARING">En preparación</option>
            <option value="READY">Listo</option><option value="ON_THE_WAY">En camino</option><option value="DELIVERED">Entregado</option>
            <option value="CANCELLED">Cancelado</option><option value="REJECTED">Rechazado</option>
          </select>
        }
      >
        Pedidos
      </Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={6} />}
      {data && !data.data.length && <Empty>{status ? 'No hay pedidos en ese estado.' : customer ? <>Todavía no has pedido. <Link to="/menu">Ver el menú</Link></> : 'Todavía no hay pedidos.'}</Empty>}
      {data && data.data.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead><tr><th>Pedido</th><th>{customer ? 'Productos' : 'Cliente'}</th><th>Estado</th><th>Pago</th><th className="num">Total</th></tr></thead>
            <tbody>
              {data.data.map((o) => (
                <tr key={o.id}>
                  <td><Link to={`/pedidos/${o.id}`}>{o.number}</Link><small>{dateTime(o.created_at)}</small></td>
                  <td>{customer ? o.items.map((i) => `${i.quantity} ${i.name}`).join(', ') : (o.customer?.name ?? '–')}</td>
                  <td><span className={statusTone(o)}>{o.status_label}</span></td>
                  <td>{PAYMENT[o.payment_method]}<small>{PAYMENT_STATUS[o.payment_status]}{!isFinal(o.status) && o.expires_at && o.payment_status === 'PENDING' ? ', en espera' : ''}</small></td>
                  <td className="num">{money(o.total_cents)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {cursor && <button type="button" className="btn" disabled={more.busy} onClick={() => void loadMore()}>Ver más antiguos</button>}
      <ErrorNote message={more.error} />
    </>
  );
}
