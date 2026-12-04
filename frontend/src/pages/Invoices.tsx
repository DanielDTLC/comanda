import { Link } from 'react-router-dom';
import { api, openFile, session, useAction, useApi } from '../api';
import { useBranch } from '../BranchPicker';
import { INVOICE, dateTime, money } from '../format';
import type { Invoice, Page } from '../types';
import { Empty, ErrorNote, Skeleton, Title } from '../ui';

type Row = Invoice & { id: number; buyer_name: string; buyer_id: string; order_id: string; order_number: string; total_cents: number };

const MODE = {
  demo: 'Modo de demostración: se firman con un certificado propio y no se envían al SRI.',
  pruebas: 'Conectado al ambiente de pruebas del SRI: estas facturas no tienen validez tributaria.',
  produccion: 'Conectado al SRI. Cada factura se emite al entregar el pedido.',
};

export default function Invoices() {
  const { id: branch, picker } = useBranch();
  const path = branch ? `/admin/invoices?branch_id=${branch}` : null;
  const { data, error, reload, setData } = useApi<Page<Row>>(path, 10000);
  const { busy, error: actionError, run } = useAction();
  const admin = session.user!.role === 'ADMIN';

  const more = () => run(async () => {
    const next = await api<Page<Row>>(`${path}&cursor=${data!.next_cursor}`);
    setData({ ...next, data: [...data!.data, ...next.data] });
  });

  return (
    <>
      <Title note={data?.data[0] && MODE[data.data[0].mode]} action={picker}>Facturas</Title>
      <ErrorNote message={error} retry={reload} />
      <ErrorNote message={actionError} />
      {!data && !error && <Skeleton rows={6} />}
      {data && !data.data.length && <Empty>Todavía no hay facturas. Se emiten solas al entregar un pedido.</Empty>}
      {data && data.data.length > 0 && (
        <div className="table-wrap">
          <table className="t-invoices">
            <thead><tr><th>Factura</th><th>Cliente</th><th>Pedido</th><th>Estado</th><th className="num">Total</th><th><span className="sr">Acciones</span></th></tr></thead>
            <tbody>
              {data.data.map((i) => (
                <tr key={i.id}>
                  <td className="num left">{i.number}<small>{dateTime(i.issued_at)}</small></td>
                  <td>{i.buyer_name}<small className="num">{i.buyer_id}</small></td>
                  <td><Link to={`/pedidos/${i.order_id}`}>{i.order_number}</Link></td>
                  <td>
                    <span className={i.status === 'AUTHORIZED' ? 'pill good' : i.status === 'REJECTED' ? 'pill bad' : 'pill'}>{INVOICE[i.status]}</span>
                    {i.message && i.status !== 'SIGNED' && <small>{i.message}</small>}
                  </td>
                  <td className="num">{money(i.total_cents)}</td>
                  <td className="num row-actions">
                    {i.status === 'REJECTED' && admin && <button type="button" className="link" disabled={busy} onClick={() => void run(async () => { await api(`/admin/invoices/${i.id}/retry`, { method: 'POST' }); await reload(); })}>Reintentar</button>}
                    {i.access_key && <button type="button" className="link" disabled={busy} aria-label={`Ver factura ${i.number}`} onClick={() => void run(() => openFile(`/orders/${i.order_id}/invoice`))}>Ver</button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {data?.next_cursor && <button type="button" className="btn" disabled={busy} onClick={() => void more()}>Ver más antiguas</button>}
    </>
  );
}
