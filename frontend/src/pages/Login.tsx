import { useState, type FormEvent } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { api, session, useAction, useApi, useTiming } from '../api';
import { HOME } from '../Shell';
import type { User } from '../types';
import { ErrorNote, Field, Logo } from '../ui';

const DEMO = [
  ['Cliente', 'cliente'], ['Caja', 'caja'], ['Cocina', 'cocina'], ['Reparto', 'repartidor1'], ['Administración', 'admin'], ['Auditoría', 'auditor'],
];

export default function Login() {
  const [creating, setCreating] = useState(false);
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const { busy, error, run } = useAction();
  const { slow } = useTiming();
  // También despierta al servidor mientras la persona escribe su clave.
  const health = useApi<{ demo: boolean }>('/health');

  const enter = (path: string, body: object) =>
    run(async () => {
      const r = await api<{ token: string; user: User }>(path, { method: 'POST', body });
      session.start(r.token, r.user);
      navigate(HOME[r.user.role]);
    });

  const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    void enter(creating ? '/auth/register' : '/auth/login', Object.fromEntries(new FormData(e.currentTarget)));
  };

  return (
    <main className="login">
      <section className="login-form">
        <div className="brand"><Logo /><span>Comanda</span></div>
        <h1>{creating ? 'Crea tu cuenta' : 'Pide, cocina y entrega'}</h1>
        {params.has('vencida') && !error && <p className="notice">Tu sesión venció. Vuelve a entrar.</p>}
        <form onSubmit={submit}>
          {creating && (
            <>
              <Field label="Nombre"><input name="name" required maxLength={120} autoComplete="name" /></Field>
              <Field label="Teléfono"><input name="phone" required maxLength={20} type="tel" autoComplete="tel" /></Field>
            </>
          )}
          <Field label="Correo"><input name="email" type="email" required autoComplete="email" /></Field>
          <Field label="Clave" hint={creating ? 'Al menos 8 caracteres, con letras y números' : undefined}>
            <input name="password" type="password" required minLength={creating ? 8 : undefined} autoComplete={creating ? 'new-password' : 'current-password'} />
          </Field>
          <ErrorNote message={error} />
          <button className="btn primary wide" disabled={busy}>{busy ? 'Un momento…' : creating ? 'Crear cuenta' : 'Entrar'}</button>
          {slow && <p className="note" role="status">El servidor está arrancando. Esto pasa solo la primera vez.</p>}
        </form>
        <button type="button" className="link" onClick={() => setCreating(!creating)}>
          {creating ? 'Ya tengo cuenta' : 'Crear una cuenta para pedir'}
        </button>
        {health.data?.demo && !creating && (
          <div className="demo">
            <h2>Entrar con una cuenta de prueba</h2>
            <div>
              {DEMO.map(([label, name]) => (
                <button key={name} type="button" className="btn" disabled={busy} onClick={() => void enter('/auth/login', { email: `${name}@demo.test`, password: 'Demo1234' })}>{label}</button>
              ))}
            </div>
          </div>
        )}
      </section>
      <img className="login-photo" src="/img/margarita.jpg" alt="Pizza margarita recién horneada con albahaca" />
    </main>
  );
}
