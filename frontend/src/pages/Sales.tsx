import { useState, type CSSProperties } from 'react';
import { useApi } from '../api';
import { PAYMENT, PROMISE_MIN, localDate, money } from '../format';
import { Dish, Empty, ErrorNote, Skeleton, Title, usePhotos } from '../ui';

type Report = {
  orders: number; total_cents: number; tax_cents: number; average_minutes_to_deliver: number | null;
  by_payment_method: { payment_method: keyof typeof PAYMENT; orders: number; total_cents: number }[];
  top_products: { product_id: number; name: string; units: number; total_cents: number }[];
};

/** Reparto de los cobros: cada forma de pago es su porción de la pizza. */
function PaymentPizza({ rows }: { rows: Report['by_payment_method'] }) {
  const total = rows.reduce((s, m) => s + Number(m.total_cents), 0) || 1;
  let from = 0;
  return (
    <div className="share" aria-hidden="true">
      {rows.map((m) => {
        const span = (Number(m.total_cents) / total) * 360;
        const style = { '--from': `${from}deg`, '--span': `${span}deg`, '--mid': `${from + span / 2}deg`, '--pull': rows.length > 1 ? '7px' : '0px' } as CSSProperties;
        from += span;
        return <div key={m.payment_method} style={style}><i /><b className="num">{PAYMENT[m.payment_method]} {Math.round(span / 3.6)} %</b></div>;
      })}
    </div>
  );
}

export default function Sales() {
  const photos = usePhotos();
  const [days, setDays] = useState(6);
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
        stats={!!r && [
          { label: 'Vendido con IVA', value: money(r.total_cents) },
          { label: 'Pedidos entregados', value: r.orders },
          { label: 'Promedio por pedido', value: r.orders ? money(Math.round(r.total_cents / r.orders)) : '–' },
          { label: `Entrega promedio, meta ${PROMISE_MIN} min`, value: avg == null ? '–' : `${Math.round(avg)} min`, alert: avg != null && avg > PROMISE_MIN },
        ]}
      >
        Ventas
      </Title>
      <ErrorNote message={error} retry={reload} />
      {!r && !error && <Skeleton rows={6} />}
      {r && (
        <div className="two sales">
          <section className="panel">
            <h2>Más vendidos, en unidades</h2>
            {!r.top_products.length && <Empty>Aquí verás los productos entregados.</Empty>}
            <ul className="bars">
              {r.top_products.map((p) => (
                <li key={p.product_id}><Dish src={photos?.get(p.product_id)} name={p.name} /><span>{p.name}</span><b className="num">{p.units}</b><i style={{ width: `${(Number(p.units) / max) * 100}%` }} /></li>
              ))}
            </ul>
          </section>
          <section className="panel">
            <h2>Por forma de pago</h2>
            {!r.by_payment_method.length ? <Empty>Sin cobros en este periodo.</Empty> : (
              <>
                <PaymentPizza rows={r.by_payment_method} />
                <table>
                  <thead><tr><th>Pago</th><th className="num">Pedidos</th><th className="num">Total</th></tr></thead>
                <tbody>{r.by_payment_method.map((m) => <tr key={m.payment_method}><td>{PAYMENT[m.payment_method]}</td><td className="num">{m.orders}</td><td className="num">{money(Number(m.total_cents))}</td></tr>)}</tbody>
              </table>
              </>
            )}
            <p className="note">Incluye {money(r.tax_cents)} de IVA.</p>
          </section>
        </div>
      )}
    </>
  );
}
