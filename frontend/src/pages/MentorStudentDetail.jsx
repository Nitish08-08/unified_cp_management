import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { apiFetch } from '../api';

export default function MentorStudentDetail() {
  const { id } = useParams();
  const [data, setData] = useState(null);
  const [noteText, setNoteText] = useState('');
  const [goalTitle, setGoalTitle] = useState('');
  const [error, setError] = useState('');

  const load = () => {
    apiFetch(`/mentor/students/${id}/`).then(setData).catch((e) => setError(e.message));
  };

  useEffect(() => { load(); }, [id]);

  const addNote = async (e) => {
    e.preventDefault();
    await apiFetch(`/mentor/students/${id}/`, { method: 'POST', body: JSON.stringify({ note_text: noteText }) });
    setNoteText('');
    load();
  };

  const addGoal = async (e) => {
    e.preventDefault();
    await apiFetch(`/mentor/students/${id}/`, { method: 'POST', body: JSON.stringify({ goal_title: goalTitle }) });
    setGoalTitle('');
    load();
  };

  if (error) return <div className="container"><div className="alert alert-error">{error}</div></div>;
  if (!data) return <div className="container"><p>Loading student details...</p></div>;

  return (
    <div className="container">
      <h1 style={{ fontSize: '1.65rem', fontWeight: 800, marginBottom: '0.25rem' }}>{data.student.name}</h1>
      <p style={{ color: 'var(--text-muted)', marginBottom: '1.5rem' }}>{data.student.email}</p>

      <div className="grid grid-2" style={{ marginBottom: '1.5rem' }}>
        <div className="card">
          <h3 style={{ marginBottom: '0.85rem' }}>Add Mentor Note</h3>
          <form onSubmit={addNote}>
            <textarea className="textarea" rows={3} placeholder="Feedback or topic recommendation..." value={noteText} onChange={(e) => setNoteText(e.target.value)} required />
            <button className="btn btn-primary" style={{ marginTop: '0.65rem' }}>Save Note</button>
          </form>
          <div style={{ marginTop: '1rem' }}>
            {data.notes.map((n) => (
              <div key={n.id} style={{ padding: '0.5rem 0', borderBottom: '1px solid var(--border)', fontSize: '0.9rem' }}>
                {n.note_text}
              </div>
            ))}
          </div>
        </div>

        <div className="card">
          <h3 style={{ marginBottom: '0.85rem' }}>Assign Goal</h3>
          <form onSubmit={addGoal} style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem' }}>
            <input className="input" placeholder="e.g. Solve 20 Graph problems" value={goalTitle} onChange={(e) => setGoalTitle(e.target.value)} required />
            <button className="btn btn-primary">Assign</button>
          </form>
          {data.goals.map((g) => (
            <div key={g.id} style={{ padding: '0.5rem 0', borderBottom: '1px solid var(--border)', display: 'flex', justifyContent: 'space-between' }}>
              <span>{g.goal_title}</span>
              <span className="badge">{g.status}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
