import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api, session, useAction, useApi } from '../api';
import { PAYMENT, PAYMENT_STATUS, dateTime, isFinal, money } from '../format';
import type { Order, Page } from '../types';
import { Dish, Empty, ErrorNote, Skeleton, Title, usePhotos } from '../ui';

const statusTone = (o: Order) => (o.status === 'DELIVERED' ? 'pill good' : o.status === 'CANCELLED' || o.status === 'REJECTED' ? 'pill bad' : 'pill live');

export default function Orders() {
  const customer = session.user!.role === 'CUSTOMER';
  const photos = usePhotos();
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
        {customer ? 'Tus pedidos' : 'Pedidos'}
      </Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={6} />}
      {data && !data.data.length && <Empty>{status ? 'No hay pedidos en ese estado.' : customer ? <>Todavía no has pedido. <Link to="/menu">Ver el menú</Link></> : 'Todavía no hay pedidos.'}</Empty>}
      {data && data.data.length > 0 && (customer ? (
        <ul className="order-cards">
          {data.data.map((o) => (
            <li key={o.id}>
              <Link to={`/pedidos/${o.id}`} className="paper order-card">
                <span className="plates">{o.items.slice(0, 3).map((i, n) => <Dish key={n} src={photos?.get(i.product_id)} name={i.name} count={i.quantity} />)}</span>
                <span className="order-what"><strong>{o.items.map((i) => `${i.quantity} ${i.name}`).join(', ')}</strong><small>{o.number}, {dateTime(o.created_at)}</small></span>
                <span className="order-end"><span className={statusTone(o)}>{o.status_label}</span><b className="price num">{money(o.total_cents)}</b></span>
              </Link>
            </li>
          ))}
        </ul>
      ) : (
        <div className="table-wrap">
          <table className="t-orders">
            <thead><tr><th>Pedido</th><th>Cliente</th><th>Platos</th><th>Estado</th><th>Pago</th><th className="num">Total</th></tr></thead>
            <tbody>
              {data.data.map((o) => (
                <tr key={o.id}>
                  <td><Link to={`/pedidos/${o.id}`}>{o.number}</Link><small>{dateTime(o.created_at)}</small></td>
                  <td>{o.customer?.name ?? '–'}</td>
                  <td><span className="plates" title={o.items.map((i) => `${i.quantity} ${i.name}`).join(', ')}>{o.items.slice(0, 4).map((i, n) => <Dish key={n} src={photos?.get(i.product_id)} name={i.name} count={i.quantity} />)}</span><span className="sr">{o.items.map((i) => `${i.quantity} ${i.name}`).join(', ')}</span></td>
                  <td><span className={statusTone(o)}>{o.status_label}</span></td>
                  <td>{PAYMENT[o.payment_method]}<small>{PAYMENT_STATUS[o.payment_status]}{!isFinal(o.status) && o.expires_at && o.payment_status === 'PENDING' ? ', en espera' : ''}</small></td>
                  <td className="num"><strong>{money(o.total_cents)}</strong></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ))}
      {cursor && <button type="button" className="btn" disabled={more.busy} onClick={() => void loadMore()}>Ver más antiguos</button>}
      <ErrorNote message={more.error} />
    </>
  );
}
