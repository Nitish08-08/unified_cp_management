import { useEffect, useState } from 'react';
import { apiFetch } from '../api';

export default function Contests() {
  const [contests, setContests] = useState([]);
  const [platforms, setPlatforms] = useState([]);
  const [platformId, setPlatformId] = useState('');
  const [contestName, setContestName] = useState('');
  const [rank, setRank] = useState('');
  const [delta, setDelta] = useState('');
  const [newRating, setNewRating] = useState('');
  const [error, setError] = useState('');

  const load = () => {
    apiFetch('/contests/').then((d) => setContests(d.contests)).catch((e) => setError(e.message));
    apiFetch('/platforms/').then((d) => {
      setPlatforms(d.platforms);
      if (d.platforms.length && !platformId) setPlatformId(String(d.platforms[0].id));
    });
  };

  useEffect(() => { load(); }, []);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    try {
      await apiFetch('/contests/', {
        method: 'POST',
        body: JSON.stringify({
          platform_id: Number(platformId),
          contest_name: contestName,
          contest_rank: rank,
          rating_change: delta,
          new_rating: newRating,
        }),
      });
      setContestName(''); setRank(''); setDelta(''); setNewRating('');
      load();
    } catch (err) {
      setError(err.message);
    }
  };

  return (
    <div className="container">
      <h1 style={{ fontSize: '1.65rem', fontWeight: 800, marginBottom: '1.25rem' }}>Contest History</h1>
      {error && <div className="alert alert-error">{error}</div>}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <h3 style={{ marginBottom: '1rem' }}>Record Contest Participation</h3>
        <form onSubmit={handleSubmit} className="grid grid-4">
          <select className="select" value={platformId} onChange={(e) => setPlatformId(e.target.value)}>
            {platforms.map((p) => <option key={p.id} value={p.id}>{p.platform_name}</option>)}
          </select>
          <input className="input" placeholder="Contest Name" value={contestName} onChange={(e) => setContestName(e.target.value)} required />
          <input className="input" type="number" placeholder="Rank" value={rank} onChange={(e) => setRank(e.target.value)} />
          <input className="input" type="number" placeholder="Rating Delta (e.g. +42)" value={delta} onChange={(e) => setDelta(e.target.value)} />
          <input className="input" type="number" placeholder="New Rating" value={newRating} onChange={(e) => setNewRating(e.target.value)} />
          <button className="btn btn-primary">Record Contest</button>
        </form>
      </div>

      <div className="card table-wrap">
        <table>
          <thead><tr><th>Contest</th><th>Platform</th><th>Rank</th><th>Delta</th><th>New Rating</th></tr></thead>
          <tbody>
            {contests.map((c) => (
              <tr key={c.id}>
                <td>{c.contest_name}</td>
                <td>{c.platform_name}</td>
                <td>#{c.contest_rank ?? '-'}</td>
                <td style={{ color: (c.rating_change || 0) >= 0 ? 'var(--success)' : 'var(--danger)' }}>
                  {(c.rating_change || 0) >= 0 ? `+${c.rating_change || 0}` : c.rating_change}
                </td>
                <td>{c.new_rating ?? '-'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
