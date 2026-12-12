import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { apiFetch } from '../api';
import { Check, X, RefreshCw } from 'lucide-react';

export default function Dashboard() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [syncing, setSyncing] = useState('');

  const load = () => {
    apiFetch('/dashboard/')
      .then(setData)
      .catch((e) => setError(e.message));
  };

  useEffect(() => { load(); }, []);

  const handleSync = async (platformName) => {
    setSyncing(platformName);
    setError('');
    try {
      await apiFetch(`/platforms/sync/${platformName}/`, { method: 'POST' });
      load();
    } catch (e) {
      setError(e.message);
    } finally {
      setSyncing('');
    }
  };

  const respondInvite = async (id, action) => {
    try {
      await apiFetch(`/mentor-invites/${id}/respond/`, {
        method: 'POST',
        body: JSON.stringify({ action }),
      });
      load();
    } catch (e) {
      setError(e.message);
    }
  };

  if (!data) return <div className="container"><p>Loading dashboard...</p></div>;

  const { user, stats, profiles, recent_contests, recent_problems, mentor_invitations, goals } = data;

  return (
    <div className="container">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '1.5rem', flexWrap: 'wrap', gap: '1rem' }}>
        <div>
          <h1 style={{ fontSize: '1.75rem', fontWeight: 800 }}>Welcome back, {user.name}</h1>
          <p style={{ color: 'var(--text-muted)', fontSize: '0.92rem' }}>Unified Competitive Programming Analytics</p>
        </div>
        <div style={{ display: 'flex', gap: '0.6rem' }}>
          <Link to="/platforms" className="btn btn-outline">Manage Platforms</Link>
          <Link to="/ai-coach" className="btn btn-primary">Ask AI Coach</Link>
        </div>
      </div>

      {error && <div className="alert alert-error">{error}</div>}

      {mentor_invitations.length > 0 && (
        <div className="card" style={{ marginBottom: '1.5rem', borderColor: 'var(--primary)' }}>
          <h3 style={{ marginBottom: '0.75rem' }}>Pending Mentor Invitations</h3>
          {mentor_invitations.map((inv) => (
            <div key={inv.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', padding: '0.5rem 0' }}>
              <span><strong>{inv.mentor_name}</strong> ({inv.mentor_email}) invited you</span>
              <div style={{ display: 'flex', gap: '0.5rem' }}>
                <button onClick={() => respondInvite(inv.id, 'accepted')} className="btn btn-success"><Check size={15} /> Accept</button>
                <button onClick={() => respondInvite(inv.id, 'rejected')} className="btn btn-danger"><X size={15} /> Decline</button>
              </div>
            </div>
          ))}
        </div>
      )}

      <div className="grid grid-4" style={{ marginBottom: '1.5rem' }}>
        <div className="card">
          <div className="stat-label">Total Solved</div>
          <div className="stat-value">{stats.total_problems_solved}</div>
        </div>
        <div className="card">
          <div className="stat-label">Contests</div>
          <div className="stat-value">{stats.total_contests}</div>
        </div>
        <div className="card">
          <div className="stat-label">Composite Score</div>
          <div className="stat-value">{stats.composite_score ?? '0.00'}</div>
        </div>
        <div className="card">
          <div className="stat-label">Consistency</div>
          <div className="stat-value">{stats.consistency_score}%</div>
        </div>
      </div>

      <h2 style={{ fontSize: '1.2rem', marginBottom: '0.85rem' }}>Linked Platforms</h2>
      <div className="grid grid-3" style={{ marginBottom: '1.5rem' }}>
        {profiles.length === 0 ? (
          <div className="card">
            <p style={{ color: 'var(--text-muted)' }}>No platforms linked yet. <Link to="/platforms" style={{ color: 'var(--accent)' }}>Link Codeforces, LeetCode, or CodeChef</Link>.</p>
          </div>
        ) : (
          profiles.map((p) => (
            <div className="card" key={p.id}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.5rem' }}>
                <span className="badge">{p.platform_name}</span>
                <button
                  onClick={() => handleSync(p.platform_name)}
                  disabled={syncing === p.platform_name}
                  className="btn btn-outline"
                  style={{ padding: '0.3rem 0.6rem', fontSize: '0.8rem' }}
                >
                  <RefreshCw size={13} /> {syncing === p.platform_name ? 'Syncing...' : 'Sync'}
                </button>
              </div>
              <div style={{ fontWeight: 700, fontSize: '1.05rem' }}>@{p.handle}</div>
              <div style={{ color: 'var(--text-muted)', fontSize: '0.88rem', marginTop: '0.35rem' }}>
                Rating: <strong>{p.current_rating ?? 0}</strong> (Max {p.max_rating ?? 0}) · Solved: <strong>{p.problems_solved}</strong>
              </div>
            </div>
          ))
        )}
      </div>

      <div className="grid grid-2">
        <div className="card">
          <h3 style={{ marginBottom: '0.85rem' }}>Recent Contests</h3>
          {recent_contests.length === 0 ? (
            <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>No contests recorded yet.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead><tr><th>Contest</th><th>Platform</th><th>Rank</th><th>Delta</th></tr></thead>
                <tbody>
                  {recent_contests.map((c) => (
                    <tr key={c.id}>
                      <td>{c.contest_name}</td>
                      <td>{c.platform_name}</td>
                      <td>#{c.contest_rank ?? '-'}</td>
                      <td style={{ color: (c.rating_change || 0) >= 0 ? 'var(--success)' : 'var(--danger)' }}>
                        {(c.rating_change || 0) >= 0 ? `+${c.rating_change || 0}` : c.rating_change}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        <div className="card">
          <h3 style={{ marginBottom: '0.85rem' }}>Recent Solved Problems</h3>
          {recent_problems.length === 0 ? (
            <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>No problems logged yet.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead><tr><th>Problem</th><th>Platform</th><th>Difficulty</th></tr></thead>
                <tbody>
                  {recent_problems.map((p) => (
                    <tr key={p.id}>
                      <td>{p.title || p.problem_code}</td>
                      <td>{p.platform_name}</td>
                      <td><span className="badge">{p.difficulty_level || 'Medium'}</span></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>

      {goals.length > 0 && (
        <div className="card" style={{ marginTop: '1.5rem' }}>
          <h3 style={{ marginBottom: '0.75rem' }}>Mentor Goals</h3>
          {goals.map((g) => (
            <div key={g.id} style={{ padding: '0.5rem 0', borderBottom: '1px solid var(--border)', display: 'flex', justifyContent: 'space-between' }}>
              <span>{g.goal_title}</span>
              <span className={`badge ${g.status === 'completed' ? 'badge-success' : 'badge-warning'}`}>{g.status}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
