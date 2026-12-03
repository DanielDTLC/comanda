import { useState, type FormEvent } from 'react';
import { api, session, useAction, useApi } from '../api';
import { useBranch } from '../BranchPicker';
import type { Page } from '../types';
import { Empty, ErrorNote, Field, Skeleton, Title } from '../ui';

type Row = { id: number; product_id: number; stock: number; min_stock: number; is_available: boolean; product: { name: string } };

export default function Inventory() {
  const { id: branch, picker } = useBranch();
  const { data, error, reload } = useApi<Page<Row>>(branch ? `/admin/inventory?branch_id=${branch}` : null);
  const canAdjust = ['ADMIN', 'KITCHEN'].includes(session.user!.role);
  const [editing, setEditing] = useState<number | null>(null);
  const { busy, error: saveError, run } = useAction();
  const low = data?.data.filter((r) => r.stock <= r.min_stock) ?? [];

  const save = (row: Row) => (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void run(async () => {
      await api('/admin/inventory/adjust', { method: 'POST', body: { branch_id: branch, product_id: row.product_id, quantity: Number(f.get('quantity')), reason: f.get('reason') } });
      setEditing(null);
      await reload();
    });
  };

  return (
    <>
      <Title note={data && (low.length ? `Por reponer: ${low.map((r) => r.product.name).join(', ')}.` : 'Todo está sobre su mínimo.')} action={picker}>Inventario</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={6} />}
      {data && !data.data.length && <Empty>Esta sucursal no tiene productos cargados.</Empty>}
      {data && data.data.length > 0 && (
        <div className="table-wrap narrow">
          <table>
            <thead><tr><th>Producto</th><th className="num">Existencias</th><th className="num">Mínimo</th>{canAdjust && <th><span className="sr">Acción</span></th>}</tr></thead>
            <tbody>
              {data.data.map((r) => (
                <tr key={r.id}>
                  <td>
                    {r.product.name}{!r.is_available && <small>No se ofrece</small>}
                    {editing === r.id && (
                      <form className="well" onSubmit={save(r)}>
                        <Field label="Cantidad" hint="Positiva si entra, negativa si sale"><input name="quantity" type="number" step={1} min={-10000} max={10000} required autoFocus /></Field>
                        <Field label="Motivo"><input name="reason" required maxLength={255} placeholder="Compra a proveedor" /></Field>
                        <ErrorNote message={saveError} />
                        <button className="btn" disabled={busy}>Guardar movimiento</button>
                      </form>
                    )}
                  </td>
                  <td className="num">{r.stock <= r.min_stock ? <span className="late">{r.stock}</span> : r.stock}</td>
                  <td className="num muted">{r.min_stock}</td>
                  {canAdjust && <td className="num"><button type="button" className="link" aria-label={`Ajustar ${r.product.name}`} onClick={() => setEditing(editing === r.id ? null : r.id)}>{editing === r.id ? 'Cerrar' : 'Ajustar'}</button></td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}
