import { useState } from 'react';
import { session, useApi } from './api';
import type { Branch } from './types';

/** El personal trabaja en su sucursal; administración y auditoría eligen cuál ver. */
export function useBranch() {
  const user = session.user!;
  const fixed = user.branch_id;
  const { data } = useApi<{ data: Branch[] }>(fixed ? null : '/branches');
  const [chosen, setChosen] = useState<number | null>(null);
  const id = fixed ?? chosen ?? data?.data[0]?.id ?? null;
  const picker = !fixed && data && data.data.length > 1 && (
    <select aria-label="Sucursal" value={id ?? ''} onChange={(e) => setChosen(Number(e.target.value))}>
      {data.data.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
    </select>
  );
  return { id, picker };
}
