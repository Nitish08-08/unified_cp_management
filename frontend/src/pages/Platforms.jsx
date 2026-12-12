import { useEffect, useState } from 'react';
import { apiFetch } from '../api';
import { RefreshCw } from 'lucide-react';

export default function Platforms() {
  const [profiles, setProfiles] = useState([]);
  const [platformName, setPlatformName] = useState('Codeforces');
  const [handle, setHandle] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const load = () => {
    apiFetch('/platforms/').then((d) => setProfiles(d.profiles)).catch((e) => setError(e.message));
  };

  useEffect(() => { load(); }, []);

  const handleLink = async (e) => {
    e.preventDefault();
    setError('');
    setMessage('');
    setLoading(true);
    try {
      const data = await apiFetch('/platforms/', {
        method: 'POST',
        body: JSON.stringify({ platform_name: platformName, handle }),
      });
      setMessage(`Synced ${data.profile.platform_name} (@${data.profile.handle}) successfully!`);
      setHandle('');
      load();
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="container" style={{ maxWidth: 900 }}>
      <h1 style={{ fontSize: '1.65rem', fontWeight: 800, marginBottom: '1.25rem' }}>Manage CP Platforms</h1>
      {error && <div className="alert alert-error">{error}</div>}
      {message && <div className="alert alert-success">{message}</div>}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <h3 style={{ marginBottom: '1rem' }}>Link & Sync Platform Handle</h3>
        <form onSubmit={handleLink} style={{ display: 'grid', gridTemplateColumns: '1fr 2fr auto', gap: '0.75rem', alignItems: 'end' }}>
          <div>
            <label className="form-label">Platform</label>
            <select className="select" value={platformName} onChange={(e) => setPlatformName(e.target.value)}>
              <option value="Codeforces">Codeforces</option>
              <option value="LeetCode">LeetCode</option>
              <option value="CodeChef">CodeChef</option>
            </select>
          </div>
          <div>
            <label className="form-label">Handle / Username</label>
            <input className="input" placeholder="e.g. tourist" value={handle} onChange={(e) => setHandle(e.target.value)} required />
          </div>
          <button className="btn btn-primary" disabled={loading}>
            <RefreshCw size={15} /> {loading ? 'Syncing...' : 'Link & Sync'}
          </button>
        </form>
      </div>

      <div className="grid grid-3">
        {profiles.map((p) => (
          <div className="card" key={p.id}>
            <span className="badge" style={{ marginBottom: '0.5rem' }}>{p.platform_name}</span>
            <h3>@{p.handle}</h3>
            <p style={{ color: 'var(--text-muted)', fontSize: '0.88rem', marginTop: '0.35rem' }}>
              Rank: {p.rank_title || 'Unrated'}<br />
              Rating: {p.current_rating ?? 0} (Max {p.max_rating ?? 0})<br />
              Solved: {p.problems_solved}
            </p>
          </div>
        ))}
      </div>
    </div>
  );
}
