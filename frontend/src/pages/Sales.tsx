import { useState } from 'react';
import { useApi } from '../api';
import { PAYMENT, PROMISE_MIN, localDate, money } from '../format';
import { Empty, ErrorNote, Skeleton, Title } from '../ui';

type Report = {
  orders: number; total_cents: number; tax_cents: number; average_minutes_to_deliver: number | null;
  by_payment_method: { payment_method: keyof typeof PAYMENT; orders: number; total_cents: number }[];
  top_products: { product_id: number; name: string; units: number; total_cents: number }[];
};

export default function Sales() {
  const [days, setDays] = useState(0);
  const from = localDate(days);
  const { data, error, reload } = useApi<{ data: Report }>(`/admin/reports/sales?from=${from}&to=${localDate()}`);
  const r = data?.data;
  const max = Math.max(1, ...(r?.top_products.map((p) => Number(p.units)) ?? []));
  const avg = r?.average_minutes_to_deliver;

  return (
    <>
      <Title
        note={r && (r.orders ? `${r.top_products[0].name} es lo más vendido, con ${r.top_products[0].units} unidades.` : 'Todavía no hay pedidos entregados en este periodo.')}
        action={
          <div className="segmented" role="group" aria-label="Periodo">
            {([[0, 'Hoy'], [6, '7 días'], [29, '30 días']] as const).map(([d, label]) => <button key={d} type="button" aria-pressed={days === d} onClick={() => setDays(d)}>{label}</button>)}
          </div>
        }
      >
        Ventas
      </Title>
      <ErrorNote message={error} retry={reload} />
      {!r && !error && <Skeleton rows={6} />}
      {r && (
        <>
          <dl className="kpis num">
            <div className="lead"><dt>Vendido con IVA</dt><dd>{money(r.total_cents)}</dd></div>
            <div><dt>Pedidos entregados</dt><dd>{r.orders}</dd></div>
            <div><dt>Promedio por pedido</dt><dd>{r.orders ? money(Math.round(r.total_cents / r.orders)) : '–'}</dd></div>
            <div><dt>Entrega promedio, meta {PROMISE_MIN} min</dt><dd>{avg == null ? '–' : `${Math.round(avg)} min`}</dd></div>
          </dl>
          <div className="two">
            <section className="panel">
              <h2>Más vendidos, en unidades</h2>
              {!r.top_products.length && <Empty>Aquí verás los productos entregados.</Empty>}
              <ul className="bars">
                {r.top_products.map((p) => (
                  <li key={p.product_id}><span>{p.name}</span><span className="num">{p.units}</span><i style={{ width: `${(Number(p.units) / max) * 100}%` }} /></li>
                ))}
              </ul>
            </section>
            <section className="panel">
              <h2>Por forma de pago</h2>
              {!r.by_payment_method.length ? <Empty>Sin cobros en este periodo.</Empty> : (
                <table>
                  <thead><tr><th>Pago</th><th className="num">Pedidos</th><th className="num">Total</th></tr></thead>
                  <tbody>{r.by_payment_method.map((m) => <tr key={m.payment_method}><td>{PAYMENT[m.payment_method]}</td><td className="num">{m.orders}</td><td className="num">{money(Number(m.total_cents))}</td></tr>)}</tbody>
                </table>
              )}
              <p className="note">Incluye {money(r.tax_cents)} de IVA.</p>
            </section>
          </div>
        </>
      )}
    </>
  );
}
