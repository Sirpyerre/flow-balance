import { useEffect, useRef, useState } from 'react';
import { IncomeError, incomeRequest } from '../lib/income-api';
import { watchPrivateSession } from '../lib/private-session';

type AdminUser = {
  id: string; name: string; email: string; createdAt: string; lastActivityAt: string | null;
  clientCount: number; projectCount: number; paymentCount: number;
};
type UsersPage = { users: AdminUser[]; page: number; pageCount: number; total: number };
type Metrics = {
  totalUsers: number; registeredToday: number; registered7d: number; registered30d: number;
  active7d: number; active30d: number; dailyRegistrations: { date: string; count: number }[];
};
type View = 'loading' | 'ready' | 'error' | 'not-found';

const dateTime = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Mexico_City' });
const day = new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'short', timeZone: 'UTC' });
const format = (value: string | null) => (value ? dateTime.format(new Date(value)) : 'Sin actividad');

export default function AdminPanel() {
  const [view, setView] = useState<View>('loading');
  const [page, setPage] = useState(1);
  const [users, setUsers] = useState<UsersPage>();
  const [metrics, setMetrics] = useState<Metrics>();
  const request = useRef<AbortController>();
  const pageRef = useRef(1);
  pageRef.current = page;

  async function load() {
    request.current?.abort();
    const current = new AbortController();
    request.current = current;
    setView('loading');
    try {
      const [nextMetrics, nextUsers] = await Promise.all([
        incomeRequest<Metrics>('/api/admin/metrics', { signal: current.signal }),
        incomeRequest<UsersPage>(`/api/admin/users?page=${pageRef.current}`, { signal: current.signal, passive: true }),
      ]);
      if (current.signal.aborted) return;
      setMetrics(nextMetrics);
      setUsers(nextUsers);
      setView('ready');
    } catch (error) {
      if (current.signal.aborted) return;
      setView(error instanceof IncomeError && error.status === 404 ? 'not-found' : 'error');
    }
  }

  useEffect(() => {
    const clear = () => { request.current?.abort(); setMetrics(undefined); setUsers(undefined); setView('loading'); };
    const session = watchPrivateSession(clear, () => void load(), clear);
    session.verify();
    return () => { session.dispose(); request.current?.abort(); };
  }, []);

  useEffect(() => { if (view === 'ready') void load(); }, [page]);

  if (view === 'not-found') return <section className="page-workspace"><h1>No encontrado</h1><p>Esta página no existe.</p><a className="button" href="/dashboard">Volver al tablero</a></section>;

  const peak = Math.max(1, ...(metrics?.dailyRegistrations.map(item => item.count) ?? [1]));
  return <section className="page-workspace admin-panel">
    <header className="page-header"><div className="page-header-text"><h1>Administración</h1>
      <p className="page-header-subtitle">{users ? `${users.total} usuarios registrados` : ''}</p></div></header>
    {view === 'loading' && <div className="state state-loading" role="status" aria-busy="true">Cargando el panel…</div>}
    {view === 'error' && <div className="state state-error" role="alert">
      <p>No se pudo cargar el panel. Revisa tu conexión.</p>
      <button className="button" type="button" onClick={() => void load()}>Reintentar panel</button>
    </div>}
    {view === 'ready' && metrics && users && <>
      <div className="admin-metrics">
        {([['Usuarios', metrics.totalUsers], ['Registros hoy', metrics.registeredToday], ['Registros 7 días', metrics.registered7d],
          ['Registros 30 días', metrics.registered30d], ['Activos 7 días', metrics.active7d], ['Activos 30 días', metrics.active30d]] as const)
          .map(([label, value]) => <section className="card panel" key={label}><h2>{label}</h2><p className="amount">{value}</p></section>)}
      </div>
      <section className="card panel" aria-labelledby="admin-daily-title">
        <h2 id="admin-daily-title">Registros por día (últimos 30 días)</h2>
        <ol className="admin-bars" role="list">
          {metrics.dailyRegistrations.map(item => <li key={item.date} title={`${day.format(new Date(item.date))}: ${item.count}`}>
            <span className="admin-bar" style={{ height: `${(item.count / peak) * 100}%` }} aria-hidden="true" />
            <span className="admin-sr">{day.format(new Date(item.date))}: {item.count} registros</span>
          </li>)}
        </ol>
      </section>
      <section className="card panel" aria-labelledby="admin-users-title">
        <h2 id="admin-users-title">Usuarios registrados</h2>
        {users.users.length === 0 ? <div className="state state-empty" role="status">Aún no hay usuarios registrados.</div> : <>
          <table className="admin-table">
            <thead><tr><th scope="col">Nombre</th><th scope="col">Correo</th><th scope="col">Alta</th><th scope="col">Última actividad</th>
              <th scope="col">Clientes</th><th scope="col">Proyectos</th><th scope="col">Cobros</th></tr></thead>
            <tbody>{users.users.map(user => <tr key={user.id}>
              <th scope="row" data-label="Nombre">{user.name}</th>
              <td data-label="Correo">{user.email}</td>
              <td data-label="Alta">{format(user.createdAt)}</td>
              <td data-label="Última actividad">{format(user.lastActivityAt)}</td>
              <td data-label="Clientes">{user.clientCount}</td>
              <td data-label="Proyectos">{user.projectCount}</td>
              <td data-label="Cobros">{user.paymentCount}</td>
            </tr>)}</tbody>
          </table>
          <nav className="admin-pager" aria-label="Paginación de usuarios">
            <button className="button" type="button" disabled={users.page <= 1} onClick={() => setPage(users.page - 1)}>Anterior</button>
            <span>Página {users.page} de {users.pageCount}</span>
            <button className="button" type="button" disabled={users.page >= users.pageCount} onClick={() => setPage(users.page + 1)}>Siguiente</button>
          </nav>
        </>}
      </section>
    </>}
  </section>;
}
