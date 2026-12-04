import { useState, type FormEvent } from 'react';
import { api, session, useAction, useApi } from '../api';
import { useBranch } from '../BranchPicker';
import { dateTime, money, toCents } from '../format';
import type { Page } from '../types';
import { Empty, ErrorNote, Field, Title } from '../ui';

type Close = { id: number; counted_cents: number; expected_cents: number; difference_cents: number; notes: string | null; created_at: string };

const difference = (c: number) => (c === 0 ? 'Cuadra' : c < 0 ? `Faltan ${money(-c)}` : `Sobran ${money(c)}`);

const BILLS = [2000, 1000, 500, 100];
const COINS = [50, 25, 10, 5, 1];

/** Suma billetes y monedas para no hacer la cuenta aparte. */
function Counter({ onTotal }: { onTotal: (cents: number) => void }) {
  const [counts, setCounts] = useState<Record<number, number>>({});
  const set = (value: number, n: number) => {
    const next = { ...counts, [value]: Math.min(9999, Math.max(0, Math.floor(n) || 0)) };
    setCounts(next);
    onTotal(Object.entries(next).reduce((sum, [v, k]) => sum + Number(v) * k, 0));
  };
  return (
    <div className="counter">
      {[BILLS, COINS].map((group, g) => (
        <ul key={g} className={g ? 'coins' : 'bills'}>
          {group.map((v) => (
            <li key={v}>
              <button type="button" onClick={() => set(v, (counts[v] ?? 0) + 1)} aria-label={`Sumar uno de ${money(v)}`}>{v >= 100 ? `$${v / 100}` : `${v}¢`}</button>
              <input type="number" min={0} inputMode="numeric" aria-label={`Cantidad de ${money(v)}`} value={counts[v] || ''} placeholder="0" onChange={(e) => set(v, e.target.valueAsNumber)} />
            </li>
          ))}
        </ul>
      ))}
    </div>
  );
}

export default function Cash() {
  const role = session.user!.role;
  const { id: branch, picker } = useBranch();
  const canSee = role !== 'CASHIER';
  const history = useApi<Page<Close>>(canSee && branch ? `/admin/cash-closes?branch_id=${branch}` : null);
  const { busy, error, run } = useAction();
  const [result, setResult] = useState<Close | null>(null);
  const [counted, setCounted] = useState('');

  const close = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void run(async () => {
      const counted_cents = toCents(String(f.get('counted')));
      if (counted_cents === null) throw new Error('Escribe el monto así: 125,50');
      const r = await api<{ data: Close }>('/admin/cash-closes', { method: 'POST', body: { branch_id: branch, counted_cents, notes: f.get('notes') || null } });
      setResult(r.data);
      setCounted('');
      await history.reload();
    });
  };

  return (
    <>
      <Title note="Cuenta el efectivo antes de ver lo que el sistema espera. Cada cierre incluye los cobros desde el anterior." action={picker}>Cierre de caja</Title>
      <div className="two">
        {role !== 'AUDITOR' && (
          <section className="paper drawer">
            <h2>{result ? difference(result.difference_cents) : 'Cuenta el cajón'}</h2>
            {result ? (
              <>
                <dl className="totals num">
                  <div><dt>Contaste</dt><dd>{money(result.counted_cents)}</dd></div>
                  <div><dt>El sistema esperaba</dt><dd>{money(result.expected_cents)}</dd></div>
                </dl>
                <button type="button" className="btn" onClick={() => setResult(null)}>Hacer otro cierre</button>
              </>
            ) : (
              <form onSubmit={close}>
                <Counter onTotal={(cents) => setCounted(cents ? (cents / 100).toFixed(2).replace('.', ',') : '')} />
                <Field label="Efectivo contado, en dólares" hint="Toca los billetes y monedas, o escribe el total."><input className="amount num" name="counted" inputMode="decimal" required placeholder="0,00" value={counted} onChange={(e) => setCounted(e.target.value)} /></Field>
                <Field label="Observación (opcional)"><input name="notes" maxLength={255} /></Field>
                <ErrorNote message={error} />
                <button className="btn primary" disabled={busy || !branch}>Cerrar caja</button>
              </form>
            )}
          </section>
        )}
        {canSee && (
          <section className="panel">
            <h2>Cierres anteriores</h2>
            <ErrorNote message={history.error} retry={history.reload} />
            {history.data && !history.data.data.length && <Empty>Esta sucursal aún no cierra caja.</Empty>}
            {history.data && history.data.data.length > 0 && (
              <table>
                <thead><tr><th>Fecha</th><th className="num">Contado</th><th className="num">Esperado</th><th className="num">Resultado</th></tr></thead>
                <tbody>{history.data.data.map((c) => <tr key={c.id}><td>{dateTime(c.created_at)}{c.notes && <small>{c.notes}</small>}</td><td className="num">{money(c.counted_cents)}</td><td className="num">{money(c.expected_cents)}</td><td className={c.difference_cents < 0 ? 'num late' : 'num'}>{difference(c.difference_cents)}</td></tr>)}</tbody>
              </table>
            )}
          </section>
        )}
      </div>
    </>
  );
}
