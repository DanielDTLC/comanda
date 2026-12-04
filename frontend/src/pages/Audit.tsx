import { useApi } from '../api';
import { dateTime } from '../format';
import type { Page } from '../types';
import { Empty, ErrorNote, Skeleton, Title } from '../ui';

type Row = { id: number; user_id: number | null; action: string; method: string; path: string; status_code: number; ip: string | null; created_at: string };

const ACTION: Record<string, string> = {
  'auth.login': 'Inicio de sesión', 'auth.logout': 'Cierre de sesión', 'auth.register': 'Cuenta nueva',
  'orders.store': 'Pedido nuevo', 'orders.status': 'Cambio de estado de un pedido', 'orders.claim': 'Entrega tomada', 'orders.assign': 'Repartidor asignado',
  'orders.transfer': 'Transferencia registrada', 'orders.refund': 'Reembolso hecho', 'orders.pay': 'Pago con tarjeta', 'orders.simulate-payment': 'Pago simulado',
  'orders.quote': 'Total calculado', 'addresses.store': 'Dirección nueva', 'addresses.destroy': 'Dirección borrada',
  'admin.products.store': 'Producto nuevo', 'admin.products.update': 'Producto editado', 'admin.products.destroy': 'Producto ocultado',
  'admin.staff.store': 'Persona agregada al equipo', 'admin.staff.update': 'Persona del equipo editada', 'admin.inventory.adjust': 'Ajuste de inventario',
  'admin.cash.store': 'Cierre de caja', 'admin.invoices.retry': 'Factura reintentada', 'payments.webhook': 'Aviso de la pasarela de pago',
};

export default function Audit() {
  const { data, error, reload } = useApi<Page<Row>>('/admin/audit');
  const failed = data?.data.filter((a) => a.status_code >= 400).length ?? 0;
  return (
    <>
      <Title
        note="Las últimas 50 acciones. La base de datos no permite editar ni borrar este registro."
        stats={!!data && [{ label: 'Acciones a la vista', value: data.data.length }, { label: 'Rechazadas', value: failed, alert: failed > 0 }]}
      >Auditoría</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={8} />}
      {data && !data.data.length && <Empty>Aún no hay acciones registradas.</Empty>}
      {data && data.data.length > 0 && (
        <div className="table-wrap">
          <table className="t-audit">
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Origen</th><th className="num">Resultado</th></tr></thead>
            <tbody>{data.data.map((a) => <tr key={a.id}><td className="num left">{dateTime(a.created_at)}</td><td>{a.user_id ? `N.º ${a.user_id}` : 'Sin sesión'}</td><td><strong>{ACTION[a.action] ?? a.action}</strong><small>{a.method} /{a.path}</small></td><td>{a.ip ?? '–'}</td><td className="num"><span className={a.status_code >= 400 ? 'pill bad' : 'pill good'}>{a.status_code >= 400 ? `Rechazada, ${a.status_code}` : 'Correcta'}</span></td></tr>)}</tbody>
          </table>
        </div>
      )}
    </>
  );
}
