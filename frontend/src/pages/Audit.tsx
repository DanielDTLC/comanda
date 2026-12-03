import { useApi } from '../api';
import { dateTime } from '../format';
import type { Page } from '../types';
import { Empty, ErrorNote, Skeleton, Title } from '../ui';

type Row = { id: number; user_id: number | null; action: string; method: string; path: string; status_code: number; ip: string | null; created_at: string };

export default function Audit() {
  const { data, error, reload } = useApi<Page<Row>>('/admin/audit');
  return (
    <>
      <Title note="Las últimas 50 acciones. La base de datos no permite editar ni borrar este registro.">Auditoría</Title>
      <ErrorNote message={error} retry={reload} />
      {!data && !error && <Skeleton rows={8} />}
      {data && !data.data.length && <Empty>Aún no hay acciones registradas.</Empty>}
      {data && data.data.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Origen</th><th className="num">Resultado</th></tr></thead>
            <tbody>{data.data.map((a) => <tr key={a.id}><td className="num left">{dateTime(a.created_at)}</td><td>{a.user_id ? `N.º ${a.user_id}` : 'Sin sesión'}</td><td>{a.action}<small>{a.method} /{a.path}</small></td><td>{a.ip ?? '–'}</td><td className={a.status_code >= 400 ? 'num late' : 'num'}>{a.status_code}</td></tr>)}</tbody>
          </table>
        </div>
      )}
    </>
  );
}
