import { useState, type FormEvent } from 'react';
import { api, session, useAction, useApi } from '../api';
import { useBranch } from '../BranchPicker';
import type { Page } from '../types';
import { Dish, Empty, ErrorNote, Field, Skeleton, Title, usePhotos } from '../ui';

type Row = { id: number; product_id: number; stock: number; min_stock: number; is_available: boolean; product: { name: string } };

export default function Inventory() {
  const photos = usePhotos();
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
      <Title
        note={data && (low.length ? `Por reponer: ${low.map((r) => r.product.name).join(', ')}.` : 'Todo está sobre su mínimo.')} action={picker}
        stats={!!data && [{ label: 'Productos', value: data.data.length }, { label: 'Porciones en total', value: data.data.reduce((n, r) => n + r.stock, 0) }, { label: 'Por reponer', value: low.length, alert: low.length > 0 }]}
      >Inventario</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={6} />}
      {data && !data.data.length && <Empty>Esta sucursal no tiene productos cargados.</Empty>}
      {data && data.data.length > 0 && (
        <ul className="shelf">
          {data.data.map((r) => {
            const top = Math.max(r.stock, r.min_stock * 5, 1);
            const short = r.stock <= r.min_stock;
            return (
              <li key={r.id} className={short ? 'panel short' : 'panel'}>
                <div className="shelf-head">
                  <Dish src={photos?.get(r.product_id)} name={r.product.name} />
                  <div><h2>{r.product.name}</h2>{!r.is_available && <small>No se ofrece</small>}</div>
                  <b className="stock num">{r.stock}</b>
                </div>
                <div className="gauge" aria-hidden="true"><i style={{ width: `${(Math.max(0, r.stock) / top) * 100}%` }} /><b style={{ left: `${(r.min_stock / top) * 100}%` }} /></div>
                <div className="shelf-foot">
                  <span className={short ? 'late' : 'muted'}>{short ? `Repón: el mínimo es ${r.min_stock}` : `Mínimo ${r.min_stock}`}</span>
                  {canAdjust && <button type="button" className="link" aria-label={`Ajustar ${r.product.name}`} onClick={() => setEditing(editing === r.id ? null : r.id)}>{editing === r.id ? 'Cerrar' : 'Ajustar'}</button>}
                </div>
                {editing === r.id && (
                  <form className="well" onSubmit={save(r)}>
                    <Field label="Cantidad" hint="Positiva si entra, negativa si sale"><input name="quantity" type="number" step={1} min={-10000} max={10000} required autoFocus /></Field>
                    <Field label="Motivo"><input name="reason" required maxLength={255} placeholder="Compra a proveedor" /></Field>
                    <ErrorNote message={saveError} />
                    <button className="btn primary" disabled={busy}>Guardar movimiento</button>
                  </form>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}
