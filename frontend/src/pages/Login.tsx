import { useState, type CSSProperties, type FormEvent } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { api, session, useAction, useApi, useTiming } from '../api';
import { InstallButton, useOnline, useThemeColor } from '../pwa';
import { HOME } from '../Shell';
import type { User } from '../types';
import { ErrorNote, Field, Logo } from '../ui';

const DEMO = [
  ['Cliente', 'cliente', 'Elige del menú, paga y sigue su pedido'],
  ['Caja', 'caja', 'Confirma pedidos y cierra la caja'],
  ['Cocina', 'cocina', 'Prepara y avisa cuando está listo'],
  ['Reparto', 'repartidor1', 'Lleva el pedido y cobra en la puerta'],
  ['Administración', 'admin', 'Maneja productos, equipo y ventas'],
  ['Auditoría', 'auditor', 'Revisa cierres, facturas y cambios'],
];

export default function Login() {
  const [creating, setCreating] = useState(false);
  const [slice, setSlice] = useState(-1); // comanda señalada: separa su porción de la pizza
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const { busy, error, run } = useAction();
  const { slow } = useTiming();
  const online = useOnline();
  useThemeColor('#8a1f4f');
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
      <header className="login-hero">
        <h1>Pide, cocina y&nbsp;entrega</h1>
        <p>Del menú a la puerta, y todos saben en qué va el pedido.</p>
        <div className={busy ? 'pizza served' : 'pizza'} aria-hidden="true">
          {DEMO.map(([label], i) => <i key={label} className={slice === i ? 'out' : undefined} style={{ '--n': i } as CSSProperties} />)}
        </div>
      </header>
      <section className="login-form">
        <div className="slip" key={creating ? 'nueva' : 'entrar'}>
        <div className="brand"><Logo /><span>Comanda</span></div>
        <h2>{creating ? 'Crea tu cuenta' : 'Entra a tu cuenta'}</h2>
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
          {!online && <p className="notice" role="status">Sin conexión. Necesitas internet para entrar.</p>}
          <ErrorNote message={error} />
          <button className="btn primary wide" disabled={busy}>{busy ? 'Un momento…' : creating ? 'Crear cuenta' : 'Entrar'}</button>
          {slow && <p className="note" role="status">El servidor está arrancando. Esto pasa solo la primera vez.</p>}
        </form>
        <button type="button" className="link" onClick={() => setCreating(!creating)}>
          {creating ? 'Ya tengo cuenta' : 'Crear una cuenta para pedir'}
        </button>
        <InstallButton className="link" />
        </div>
      </section>
      <section className="login-kitchen" aria-label="Cuentas de prueba">
        <picture>
          <source media="(max-width: 760px)" srcSet="/img/horno-movil.webp" />
          <img src="/img/horno.webp" alt="Pizzas cocinándose junto al fuego en un horno de leña" />
        </picture>
        {health.data?.demo && (
          <>
            <h2>Pruébalo sin registrarte: toma una comanda</h2>
            <ul className="tickets">
              {DEMO.map(([label, name, does], i) => (
                <li key={name}>
                  <button type="button" disabled={busy} onPointerEnter={() => setSlice(i)} onPointerLeave={() => setSlice(-1)} onFocus={() => setSlice(i)} onBlur={() => setSlice(-1)}
                    onClick={() => void enter('/auth/login', { email: `${name}@demo.test`, password: 'Demo1234' })}>
                    <strong>{label}</strong>
                    <span>{does}</span>
                    <b>Entrar</b>
                  </button>
                </li>
              ))}
            </ul>
          </>
        )}
        <small>Foto: Basheer Tome (CC BY 2.0)</small>
      </section>
    </main>
  );
}
