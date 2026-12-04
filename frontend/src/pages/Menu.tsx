import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, useAction, useApi } from '../api';
import { money } from '../format';
import type { Address, Billing, Branch, Category, Health, Order, Product, Totals } from '../types';
import { ErrorNote, Field, Skeleton, Title } from '../ui';

type Line = { key: string; product: Product; optionIds: number[]; quantity: number };

const lineUnit = (l: Line) => l.product.price_cents + l.product.options.filter((o) => l.optionIds.includes(o.id)).reduce((s, o) => s + o.price_cents, 0);

function ProductCard({ product, onAdd }: { product: Product; onAdd: (p: Product, options: number[]) => void }) {
  const [options, setOptions] = useState<number[]>([]);
  const extra = product.options.filter((o) => options.includes(o.id)).reduce((s, o) => s + o.price_cents, 0);
  return (
    <article className={product.available ? 'dish' : 'dish out'}>
      <div className="dish-photo">
        {product.image_url && <img src={product.image_url} alt="" loading="lazy" width={320} height={200} />}
        <b className="price num">{money(product.price_cents)}</b>
      </div>
      <div className="dish-body">
        <h3>{product.name}</h3>
        {product.description && <p className="note">{product.description}</p>}
        {product.options.map((o) => (
          <label key={o.id} className="check">
            <input
              type="checkbox" checked={options.includes(o.id)} disabled={!product.available}
              onChange={(e) => setOptions(e.target.checked ? [...options, o.id] : options.filter((x) => x !== o.id))}
            />
            <span>{o.name}</span>
            <span className="num muted">+{money(o.price_cents)}</span>
          </label>
        ))}
        <button
          type="button" className="btn primary" disabled={!product.available}
          aria-label={product.available ? `Agregar ${product.name}` : `${product.name} está agotado`}
          onClick={() => { onAdd(product, options); setOptions([]); }}
        >
          {product.available ? <>Agregar{extra > 0 && ` ${money(product.price_cents + extra)}`}</> : 'Agotado'}
        </button>
      </div>
    </article>
  );
}

function NewAddress({ onSaved, onCancel }: { onSaved: (a: Address) => void; onCancel?: () => void }) {
  const { busy, error, run } = useAction();
  const [point, setPoint] = useState<{ lat: number; lng: number } | null>(null);
  const [geoError, setGeoError] = useState<string | null>(null);

  const locate = () => {
    setGeoError(null);
    if (!navigator.geolocation) return setGeoError('Este navegador no permite ubicarte. Escribe las coordenadas.');
    navigator.geolocation.getCurrentPosition(
      (p) => setPoint({ lat: p.coords.latitude, lng: p.coords.longitude }),
      () => setGeoError('No pudimos ubicarte. Escribe las coordenadas o permite la ubicación.'),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  };
  const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const body = Object.fromEntries(new FormData(e.currentTarget));
    void run(async () => onSaved((await api<{ data: Address }>('/addresses', { method: 'POST', body })).data));
  };

  return (
    <form className="well" onSubmit={submit}>
      <Field label="Nombre del lugar"><input name="label" placeholder="Casa" required maxLength={60} /></Field>
      <Field label="Dirección"><input name="line" required maxLength={255} autoComplete="street-address" /></Field>
      <Field label="Referencia (opcional)"><input name="reference" maxLength={255} /></Field>
      <button type="button" className="btn" onClick={locate}>Usar mi ubicación</button>
      <ErrorNote message={geoError} />
      <div className="pair" key={point ? `${point.lat},${point.lng}` : 'vacio'}>
        <Field label="Latitud"><input name="lat" required inputMode="decimal" defaultValue={point?.lat.toFixed(6)} placeholder="-0.205" /></Field>
        <Field label="Longitud"><input name="lng" required inputMode="decimal" defaultValue={point?.lng.toFixed(6)} placeholder="-78.493" /></Field>
      </div>
      <ErrorNote message={error} />
      <div className="actions">
        <button className="btn" disabled={busy}>Guardar dirección</button>
        {onCancel && <button type="button" className="link" onClick={onCancel}>Cancelar</button>}
      </div>
    </form>
  );
}

function BillingForm({ onSaved, onCancel }: { onSaved: (b: Billing) => void; onCancel: () => void }) {
  const [type, setType] = useState<Billing['id_type']>('05');
  return (
    <form className="well" onSubmit={(e) => {
      e.preventDefault();
      const f = Object.fromEntries([...new FormData(e.currentTarget)].map(([k, v]) => [k, String(v).trim() || null]));
      onSaved(f as unknown as Billing);
    }}>
      <Field label="Identificación">
        <select name="id_type" value={type} onChange={(e) => setType(e.target.value as Billing['id_type'])}>
          <option value="05">Cédula</option><option value="04">RUC</option><option value="06">Pasaporte</option>
        </select>
      </Field>
      <Field label="Número"><input name="id_number" required maxLength={20} inputMode={type === '06' ? 'text' : 'numeric'} pattern={{ '04': '\\d{13}', '05': '\\d{10}', '06': '[A-Za-z0-9]{3,20}' }[type]} title={{ '04': '13 dígitos', '05': '10 dígitos', '06': 'Letras y números' }[type]} /></Field>
      <Field label="Nombre o razón social"><input name="name" required maxLength={300} autoComplete="name" /></Field>
      <Field label="Dirección (opcional)"><input name="address" maxLength={300} /></Field>
      <Field label="Correo para la factura (opcional)" hint="Si lo dejas vacío, usamos el de tu cuenta."><input name="email" type="email" maxLength={255} autoComplete="email" /></Field>
      <div className="actions">
        <button className="btn">Usar estos datos</button>
        <button type="button" className="link" onClick={onCancel}>Cancelar</button>
      </div>
    </form>
  );
}

export default function Menu() {
  const navigate = useNavigate();
  const branches = useApi<{ data: Branch[] }>('/branches');
  const addresses = useApi<{ data: Address[] }>('/addresses');
  const [branchId, setBranchId] = useState<number | null>(null);
  const branch = branches.data?.data.find((b) => b.id === branchId) ?? branches.data?.data.find((b) => b.is_open) ?? branches.data?.data[0];
  const menu = useApi<{ data: Category[] }>(branch ? `/branches/${branch.id}/menu` : null);

  const [lines, setLines] = useState<Line[]>([]);
  const [type, setType] = useState<Order['type']>('DELIVERY');
  const [method, setMethod] = useState<Order['payment_method']>('CASH');
  const [addressId, setAddressId] = useState<number | null>(null);
  const [adding, setAdding] = useState(false);
  const [coupon, setCoupon] = useState('');
  const [appliedCoupon, setAppliedCoupon] = useState('');
  const [notes, setNotes] = useState('');
  const [billing, setBilling] = useState<Billing | null>(null);
  const [billingOpen, setBillingOpen] = useState(false);
  const health = useApi<Health>('/health');
  const { busy, error, run } = useAction();

  const address = addresses.data?.data.find((a) => a.id === addressId) ?? addresses.data?.data[0];
  const count = lines.reduce((s, l) => s + l.quantity, 0);

  const add = (product: Product, optionIds: number[]) => {
    const key = `${product.id}:${[...optionIds].sort().join(',')}`;
    setLines((prev) => prev.some((l) => l.key === key)
      ? prev.map((l) => (l.key === key ? { ...l, quantity: Math.min(50, l.quantity + 1) } : l))
      : [...prev, { key, product, optionIds, quantity: 1 }]);
  };
  const change = (key: string, delta: number) =>
    setLines((prev) => prev.map((l) => (l.key === key ? { ...l, quantity: Math.min(50, l.quantity + delta) } : l)).filter((l) => l.quantity > 0));

  const request = useMemo(() => {
    if (!lines.length || !branch || (type === 'DELIVERY' && !address)) return null;
    return {
      branch_id: branch.id, type, address_id: type === 'DELIVERY' ? address!.id : null, payment_method: method,
      coupon_code: appliedCoupon || null, billing,
      items: lines.map((l) => ({ product_id: l.product.id, quantity: l.quantity, option_ids: l.optionIds })),
    };
  }, [lines, branch?.id, type, address?.id, method, appliedCoupon, billing]);

  // El total siempre lo calcula el servidor. Se espera a que el cliente deje de tocar para no pedirlo en cada clic.
  const [quote, setQuote] = useState<Totals | null>(null);
  const [quoteError, setQuoteError] = useState<string | null>(null);
  useEffect(() => {
    setQuote(null);
    setQuoteError(null);
    if (!request) return;
    let current = true;
    const t = setTimeout(() => {
      api<{ data: Totals }>('/orders/quote', { method: 'POST', body: request })
        .then((r) => current && setQuote(r.data))
        .catch((e) => current && setQuoteError(e.message));
    }, 300);
    return () => { current = false; clearTimeout(t); };
  }, [request]);

  // La misma compra conserva su clave aunque se reintente; si cambia el contenido, la clave cambia.
  const attempt = useRef({ content: '', key: '' });
  const submit = () => run(async () => {
    const body = { ...request, notes: notes.trim() || null };
    const content = JSON.stringify(body);
    if (attempt.current.content !== content) attempt.current = { content, key: crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}` };
    const { data } = await api<{ data: Order }>('/orders', { method: 'POST', body, headers: { 'Idempotency-Key': attempt.current.key } });
    navigate(`/pedidos/${data.id}`);
  });

  return (
    <>
      <Title
        note={branch && (branch.is_open ? `${branch.name} está abierta y reparte hasta ${branch.delivery_radius_km}\u00a0km.` : `${branch.name} atiende de ${branch.opens_at} a ${branch.closes_at}.`)}
        action={(branches.data?.data.length ?? 0) > 1 && (
          <select aria-label="Sucursal" value={branch?.id ?? ''} onChange={(e) => { setBranchId(Number(e.target.value)); setLines([]); }}>
            {branches.data!.data.map((b) => <option key={b.id} value={b.id}>{b.name}{b.is_open ? '' : ' (cerrada)'}</option>)}
          </select>
        )}
        art={<span className="menu-pizza" style={{ transform: `rotate(${count * 60}deg)` }} aria-hidden="true" />}
      >
        ¿Qué se te antoja&nbsp;hoy?
      </Title>
      <ErrorNote message={branches.error ?? menu.error} retry={branches.error ? branches.reload : menu.reload} />
      <div className="order-layout">
        <div>
          {!menu.data && !menu.error && <Skeleton rows={6} />}
          {menu.data && (
            <nav className="menu-tabs" aria-label="Categorías">
              {menu.data.data.map((c) => <a key={c.id} href={`#categoria-${c.id}`}>{c.name}</a>)}
            </nav>
          )}
          {menu.data?.data.map((c) => (
            <section key={c.id} className="dishes" id={`categoria-${c.id}`}>
              <h2>{c.name}</h2>
              <div>{c.products.map((p) => <ProductCard key={p.id} product={p} onAdd={add} />)}</div>
            </section>
          ))}
          {count > 0 && <a className="cart-jump" href="#pedido">Ver tu pedido ({count})</a>}
        </div>

        <section className="paper cart" id="pedido" aria-labelledby="cart-title">
          <h2 id="cart-title">Tu pedido</h2>
          {!lines.length && <p className="cart-empty">Agrega un plato y aquí se arma tu comanda, con el envío incluido.</p>}
          <ul className="lines">
            {lines.map((l) => (
              <li key={l.key}>
                <div>
                  <strong>{l.product.name}</strong>
                  {l.optionIds.length > 0 && <small>{l.product.options.filter((o) => l.optionIds.includes(o.id)).map((o) => o.name).join(', ')}</small>}
                </div>
                <div className="stepper">
                  <button type="button" aria-label={`Quitar uno de ${l.product.name}`} onClick={() => change(l.key, -1)}>−</button>
                  <span className="num" aria-live="polite">{l.quantity}</span>
                  <button type="button" aria-label={`Agregar uno de ${l.product.name}`} onClick={() => change(l.key, 1)}>+</button>
                </div>
                <span className="num">{money(lineUnit(l) * l.quantity)}</span>
              </li>
            ))}
          </ul>

          {lines.length > 0 && (
            <>
              <div className="segmented" role="group" aria-label="Forma de entrega">
                <button type="button" aria-pressed={type === 'DELIVERY'} onClick={() => setType('DELIVERY')}>A domicilio</button>
                <button type="button" aria-pressed={type === 'PICKUP'} onClick={() => setType('PICKUP')}>Retiro en local</button>
              </div>
              {type === 'DELIVERY' && addresses.data && (
                adding || !address
                  ? <NewAddress onCancel={address && (() => setAdding(false))} onSaved={(a) => { setAdding(false); setAddressId(a.id); void addresses.reload(); }} />
                  : (
                    <Field label="Entregar en">
                      <select value={address.id} onChange={(e) => (e.target.value === 'new' ? setAdding(true) : setAddressId(Number(e.target.value)))}>
                        {addresses.data.data.map((a) => <option key={a.id} value={a.id}>{a.label}: {a.line}</option>)}
                        <option value="new">Agregar otra dirección</option>
                      </select>
                    </Field>
                  )
              )}
              <Field label="Pago">
                <select value={method} onChange={(e) => setMethod(e.target.value as Order['payment_method'])}>
                  <option value="CASH">Efectivo al recibir</option>
                  {health.data?.cards !== false && <option value="CARD">Tarjeta en línea</option>}
                  <option value="TRANSFER">Transferencia</option>
                </select>
              </Field>
              {billingOpen
                ? <BillingForm onCancel={() => setBillingOpen(false)} onSaved={(b) => { setBilling(b); setBillingOpen(false); }} />
                : (
                  <Field label="Factura a nombre de">
                    <select value={billing ? 'data' : 'final'} onChange={(e) => (e.target.value === 'new' ? setBillingOpen(true) : e.target.value === 'final' && setBilling(null))}>
                      <option value="final">Consumidor final</option>
                      {billing && <option value="data">{billing.name}, {billing.id_number}</option>}
                      <option value="new">{billing ? 'Usar otros datos' : 'Agregar mis datos'}</option>
                    </select>
                  </Field>
                )}
              <form className="joined" onSubmit={(e) => { e.preventDefault(); setAppliedCoupon(coupon.trim()); }}>
                <Field label="Cupón (opcional)"><input value={coupon} onChange={(e) => setCoupon(e.target.value)} maxLength={30} /></Field>
                {appliedCoupon && appliedCoupon === coupon.trim()
                  ? <button type="button" className="btn" onClick={() => { setCoupon(''); setAppliedCoupon(''); }}>Quitar</button>
                  : <button className="btn" disabled={!coupon.trim()}>Aplicar</button>}
              </form>
              <Field label="Nota para cocina (opcional)"><input value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={500} /></Field>

              <ErrorNote message={quoteError} />
              {quote && <TotalsList totals={quote} />}
              <ErrorNote message={error} />
              <button type="button" className="btn primary wide" disabled={!quote || busy} onClick={() => void submit()}>
                {busy ? 'Enviando…' : quote ? `Pedir por ${money(quote.total_cents)}` : 'Pedir'}
              </button>
            </>
          )}
        </section>
      </div>
      <p className="credits">
        Fotos: rawpixel (CC0); BanjoZebra (CC BY 4.0); stu_spivack (CC BY-SA 2.0); La Piazza Pizzeria (CC BY 2.0); Bernard Gagnon (CC BY-SA 3.0); Kurt Kaiser (CC0).
      </p>
    </>
  );
}

export function TotalsList({ totals: t }: { totals: Totals }) {
  return (
    <dl className="totals num">
      <div><dt>Productos</dt><dd>{money(t.subtotal_cents)}</dd></div>
      {t.discount_cents > 0 && <div><dt>Descuento</dt><dd>−{money(t.discount_cents)}</dd></div>}
      {t.distance_km !== null && <div><dt>Envío ({t.distance_km.toFixed(1)} km)</dt><dd>{money(t.delivery_fee_cents)}</dd></div>}
      <div><dt>IVA</dt><dd>{money(t.tax_cents)}</dd></div>
      <div className="grand"><dt>Total</dt><dd>{money(t.total_cents)}</dd></div>
    </dl>
  );
}
