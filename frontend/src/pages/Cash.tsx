import { useState, type FormEvent } from 'react';
import { api, session, useAction, useApi } from '../api';
import { useBranch } from '../BranchPicker';
import { dateTime, money, toCents } from '../format';
import type { Page } from '../types';
import { Empty, ErrorNote, Field, Title } from '../ui';

type Close = { id: number; counted_cents: number; expected_cents: number; difference_cents: number; notes: string | null; created_at: string };

const difference = (c: number) => (c === 0 ? 'Cuadra' : c < 0 ? `Faltan ${money(-c)}` : `Sobran ${money(c)}`);

export default function Cash() {
  const role = session.user!.role;
  const { id: branch, picker } = useBranch();
  const canSee = role !== 'CASHIER';
  const history = useApi<Page<Close>>(canSee && branch ? `/admin/cash-closes?branch_id=${branch}` : null);
  const { busy, error, run } = useAction();
  const [result, setResult] = useState<Close | null>(null);

  const close = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void run(async () => {
      const counted_cents = toCents(String(f.get('counted')));
      if (counted_cents === null) throw new Error('Escribe el monto así: 125,50');
      const r = await api<{ data: Close }>('/admin/cash-closes', { method: 'POST', body: { branch_id: branch, counted_cents, notes: f.get('notes') || null } });
      setResult(r.data);
      await history.reload();
    });
  };

  return (
    <>
      <Title note="Cuenta el efectivo antes de ver lo que el sistema espera. Cada cierre incluye los cobros desde el anterior." action={picker}>Cierre de caja</Title>
      <div className="two">
        {role !== 'AUDITOR' && (
          <section className="panel">
            <h2>{result ? difference(result.difference_cents) : 'Nuevo cierre'}</h2>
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
                <Field label="Efectivo contado, en dólares"><input name="counted" inputMode="decimal" required placeholder="125,50" /></Field>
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
