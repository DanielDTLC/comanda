import { useState, type FormEvent } from 'react';
import { api, session, useAction, useApi } from '../api';
import { ROLE } from '../format';
import type { Branch, Page, Role, User } from '../types';
import { ErrorNote, Field, Skeleton, Title, initials } from '../ui';

type Row = User & { is_active: boolean };
const BRANCH_ROLES: Role[] = ['CASHIER', 'KITCHEN', 'DRIVER'];

export default function Staff() {
  const { data, error, reload } = useApi<Page<Row>>('/admin/staff');
  const branches = useApi<{ data: Branch[] }>('/admin/branches');
  const [adding, setAdding] = useState(false);
  const [role, setRole] = useState<Role>('CASHIER');
  const { busy, error: saveError, run } = useAction();
  const active = branches.data?.data.filter((b) => b.is_active) ?? [];
  const branchName = (id: number | null) => branches.data?.data.find((b) => b.id === id)?.name ?? (active.length > 1 ? 'Todas las sucursales' : '');

  const save = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.currentTarget));
    void run(async () => { await api('/admin/staff', { method: 'POST', body }); setAdding(false); await reload(); });
  };
  const toggle = (u: Row) => run(async () => { await api(`/admin/staff/${u.id}`, { method: 'PUT', body: { is_active: !u.is_active } }); await reload(); });

  return (
    <>
      <Title note="Al desactivar a alguien se cierran sus sesiones al instante." action={<button type="button" className="btn primary" onClick={() => setAdding(true)}>Agregar persona</button>}>El equipo</Title>
      <ErrorNote message={error ?? (adding ? null : saveError)} retry={error ? reload : undefined} />
      {adding && (
        <form className="panel editor" onSubmit={save}>
          <h2>Agregar persona</h2>
          <div className="pair"><Field label="Nombre"><input name="name" required maxLength={120} autoFocus /></Field><Field label="Teléfono (opcional)"><input name="phone" type="tel" maxLength={20} /></Field></div>
          <div className="pair"><Field label="Correo"><input name="email" type="email" required autoComplete="off" /></Field><Field label="Clave inicial" hint="Al menos 8 caracteres, con letras y números"><input name="password" type="password" minLength={8} required autoComplete="new-password" /></Field></div>
          <div className="pair">
            <Field label="Función"><select name="role" value={role} onChange={(e) => setRole(e.target.value as Role)}>{(Object.keys(ROLE) as Role[]).filter((r) => r !== 'CUSTOMER').map((r) => <option key={r} value={r}>{ROLE[r]}</option>)}</select></Field>
            {BRANCH_ROLES.includes(role) && <Field label="Sucursal"><select name="branch_id" required>{active.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>}
          </div>
          <ErrorNote message={saveError} />
          <div className="actions"><button className="btn primary" disabled={busy}>Guardar</button><button type="button" className="link" onClick={() => setAdding(false)}>Cancelar</button></div>
        </form>
      )}
      {!data && !error && <Skeleton rows={6} />}
      {data && (
        <ul className="badges">
          {data.data.map((u) => (
            <li key={u.id} className={u.is_active ? 'badge' : 'badge off'} data-role={u.role}>
              <header><span className="avatar" aria-hidden="true">{initials(u.name)}</span><b>{ROLE[u.role]}</b></header>
              <h2>{u.name}</h2>
              <p>{u.email}<small>{branchName(u.branch_id)}</small></p>
              {u.id === session.user!.id
                ? <p className="muted">Eres tú</p>
                : <button type="button" className="link" disabled={busy} aria-label={`${u.is_active ? 'Desactivar' : 'Activar'} a ${u.name}`} onClick={() => void toggle(u)}>{u.is_active ? 'Desactivar' : 'Activar'}</button>}
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
