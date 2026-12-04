import { useState, type FormEvent } from 'react';
import { api, useAction, useApi } from '../api';
import { money, toCents } from '../format';
import type { Option, Page } from '../types';
import { ErrorNote, Field, Skeleton, Title } from '../ui';

type Row = { id: number; name: string; description: string | null; price_cents: number; image_url: string | null; is_active: boolean; category_id: number; category: { name: string }; options: Option[] };

export default function Products() {
  const { data, error, reload } = useApi<Page<Row>>('/admin/products');
  const categories = useApi<{ data: { id: number; name: string }[] }>('/admin/categories');
  const [editing, setEditing] = useState<Row | 'new' | null>(null);
  const { busy, error: saveError, run } = useAction();
  const row = editing === 'new' ? null : editing;

  const save = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void run(async () => {
      const price_cents = toCents(String(f.get('price')));
      if (price_cents === null) throw new Error('Escribe el precio así: 5,50');
      const body = { name: f.get('name'), description: f.get('description') || null, category_id: Number(f.get('category_id')), price_cents };
      await api(row ? `/admin/products/${row.id}` : '/admin/products', { method: row ? 'PUT' : 'POST', body });
      setEditing(null);
      await reload();
    });
  };
  const toggle = (p: Row) => run(async () => { await api(`/admin/products/${p.id}`, { method: 'PUT', body: { is_active: !p.is_active } }); await reload(); });

  return (
    <>
      <Title note="Los cambios se ven en el menú al instante. Los pedidos anteriores conservan su precio." action={<button type="button" className="btn primary" onClick={() => setEditing('new')}>Nuevo producto</button>}>La carta</Title>
      <ErrorNote message={error ?? (editing ? null : saveError)} retry={error ? reload : undefined} />
      {editing && (
        <form className="panel editor" key={row?.id ?? 'new'} onSubmit={save}>
          <h2>{row ? `Editar ${row.name}` : 'Nuevo producto'}</h2>
          <Field label="Nombre"><input name="name" required maxLength={255} defaultValue={row?.name} autoFocus /></Field>
          <Field label="Descripción (opcional)"><input name="description" maxLength={2000} defaultValue={row?.description ?? ''} /></Field>
          <div className="pair">
            <Field label="Categoría"><select name="category_id" defaultValue={row?.category_id}>{categories.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
            <Field label="Precio sin IVA, en dólares"><input name="price" required inputMode="decimal" defaultValue={row ? (row.price_cents / 100).toFixed(2).replace('.', ',') : ''} /></Field>
          </div>
          {!row && <p className="note">Para venderlo, agrega existencias en Inventario después de guardarlo.</p>}
          <ErrorNote message={saveError} />
          <div className="actions"><button className="btn primary" disabled={busy}>Guardar</button><button type="button" className="link" onClick={() => setEditing(null)}>Cancelar</button></div>
        </form>
      )}
      {!data && !error && <Skeleton rows={6} />}
      {data && (
        <ul className="catalog">
          {data.data.map((p) => (
            <li key={p.id} className={p.is_active ? 'dish' : 'dish out'}>
              <div className="dish-photo">
                {p.image_url && <img src={p.image_url} alt="" loading="lazy" width={320} height={200} />}
                <b className="price num">{money(p.price_cents)}</b>
              </div>
              <div className="dish-body">
                <h3>{p.name}</h3>
                <p className="note">{p.description}</p>
                <p className="muted">{p.category.name}{p.options.length > 0 && `. Extras: ${p.options.map((o) => o.name.toLowerCase()).join(', ')}`}</p>
                <div className="actions">
                  <button type="button" className="btn" aria-label={`Editar ${p.name}`} onClick={() => { setEditing(p); window.scrollTo({ top: 0 }); }}>Editar</button>
                  <button type="button" className="link" disabled={busy} aria-label={`${p.is_active ? 'Ocultar' : 'Mostrar'} ${p.name}`} onClick={() => void toggle(p)}>{p.is_active ? 'Ocultar del menú' : 'Mostrar en el menú'}</button>
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
