import { useEffect, useState } from 'react';
import { apiFetch } from '../api';

export default function Problems() {
  const [problems, setProblems] = useState([]);
  const [platforms, setPlatforms] = useState([]);
  const [platformId, setPlatformId] = useState('');
  const [code, setCode] = useState('');
  const [title, setTitle] = useState('');
  const [difficulty, setDifficulty] = useState('Medium');
  const [topic, setTopic] = useState('');
  const [error, setError] = useState('');

  const load = () => {
    apiFetch('/problems/').then((d) => setProblems(d.problems)).catch((e) => setError(e.message));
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
      await apiFetch('/problems/', {
        method: 'POST',
        body: JSON.stringify({
          platform_id: Number(platformId),
          problem_code: code,
          title: title || code,
          difficulty_level: difficulty,
          topic: topic || 'General',
        }),
      });
      setCode(''); setTitle(''); setTopic('');
      load();
    } catch (err) {
      setError(err.message);
    }
  };

  return (
    <div className="container">
      <h1 style={{ fontSize: '1.65rem', fontWeight: 800, marginBottom: '1.25rem' }}>Solved Problems Log</h1>
      {error && <div className="alert alert-error">{error}</div>}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <h3 style={{ marginBottom: '1rem' }}>Log Solved Problem</h3>
        <form onSubmit={handleSubmit} className="grid grid-3">
          <select className="select" value={platformId} onChange={(e) => setPlatformId(e.target.value)}>
            {platforms.map((p) => <option key={p.id} value={p.id}>{p.platform_name}</option>)}
          </select>
          <input className="input" placeholder="Problem Code (e.g. 1900A)" value={code} onChange={(e) => setCode(e.target.value)} required />
          <input className="input" placeholder="Title" value={title} onChange={(e) => setTitle(e.target.value)} />
          <select className="select" value={difficulty} onChange={(e) => setDifficulty(e.target.value)}>
            <option value="Easy">Easy</option>
            <option value="Medium">Medium</option>
            <option value="Hard">Hard</option>
          </select>
          <input className="input" placeholder="Topic (e.g. DP, Graphs)" value={topic} onChange={(e) => setTopic(e.target.value)} />
          <button className="btn btn-primary">Add Problem</button>
        </form>
      </div>

      <div className="card table-wrap">
        <table>
          <thead><tr><th>Code</th><th>Title</th><th>Platform</th><th>Difficulty</th><th>Topic</th></tr></thead>
          <tbody>
            {problems.map((p) => (
              <tr key={p.id}>
                <td><code>{p.problem_code}</code></td>
                <td>{p.title}</td>
                <td>{p.platform_name}</td>
                <td><span className="badge">{p.difficulty_level}</span></td>
                <td>{p.topic}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
