import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { apiFetch } from '../api';

export default function MentorDashboard() {
  const [data, setData] = useState(null);
  const [studentEmail, setStudentEmail] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  const load = () => {
    apiFetch('/mentor/dashboard/').then(setData).catch((e) => setError(e.message));
  };

  useEffect(() => { load(); }, []);

  const inviteStudent = async (e) => {
    e.preventDefault();
    setError('');
    setMessage('');
    try {
      await apiFetch('/mentor/invite/', {
        method: 'POST',
        body: JSON.stringify({ student_email: studentEmail }),
      });
      setMessage(`Invitation sent to ${studentEmail}`);
      setStudentEmail('');
      load();
    } catch (err) {
      setError(err.message);
    }
  };

  if (!data) return <div className="container"><p>Loading Mentor Command Center...</p></div>;

  return (
    <div className="container">
      <h1 style={{ fontSize: '1.75rem', fontWeight: 800, marginBottom: '1.25rem' }}>Mentor Command Center</h1>
      {error && <div className="alert alert-error">{error}</div>}
      {message && <div className="alert alert-success">{message}</div>}

      <div className="card" style={{ marginBottom: '1.5rem' }}>
        <h3 style={{ marginBottom: '0.85rem' }}>Invite Student</h3>
        <form onSubmit={inviteStudent} style={{ display: 'flex', gap: '0.75rem' }}>
          <input className="input" type="email" placeholder="student@example.com" value={studentEmail} onChange={(e) => setStudentEmail(e.target.value)} required />
          <button className="btn btn-primary">Send Invite</button>
        </form>
      </div>

      <h2 style={{ fontSize: '1.2rem', marginBottom: '0.85rem' }}>Assigned Students ({data.students.length})</h2>
      <div className="grid grid-3" style={{ marginBottom: '1.5rem' }}>
        {data.students.map((item) => (
          <div className="card" key={item.student.id}>
            <h3>{item.student.name}</h3>
            <p style={{ color: 'var(--text-muted)', fontSize: '0.85rem', marginBottom: '0.75rem' }}>{item.student.email}</p>
            <p style={{ fontSize: '0.9rem', marginBottom: '0.85rem' }}>
              Solved: <strong>{item.stats?.total_problems_solved ?? 0}</strong> · Composite: <strong>{item.stats?.composite_score ?? '0.00'}</strong>
            </p>
            <Link to={`/mentor/students/${item.student.id}`} className="btn btn-outline" style={{ width: '100%' }}>
              View Profile & Notes
            </Link>
          </div>
        ))}
      </div>

      {data.pending_invitations.length > 0 && (
        <div className="card">
          <h3 style={{ marginBottom: '0.65rem' }}>Pending Invitations</h3>
          {data.pending_invitations.map((inv) => (
            <div key={inv.id} style={{ padding: '0.4rem 0', color: 'var(--text-muted)' }}>
              {inv.student_name} ({inv.student_email}) — <span className="badge badge-warning">Pending</span>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
