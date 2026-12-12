import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { BarChart3, Bot, ShieldCheck, Zap } from 'lucide-react';

export default function Landing() {
  const { user } = useAuth();

  return (
    <div className="container" style={{ paddingTop: '3rem', paddingBottom: '4rem' }}>
      <div style={{ textAlign: 'center', maxWidth: 760, margin: '0 auto 3rem' }}>
        <span className="badge" style={{ marginBottom: '1rem' }}>Django + React + Groq AI</span>
        <h1 style={{ fontSize: '2.8rem', fontWeight: 800, letterSpacing: '-0.03em', lineHeight: 1.15, marginBottom: '1rem' }}>
          Unified Competitive Programming & Mentor Command Center
        </h1>
        <p style={{ color: 'var(--text-muted)', fontSize: '1.1rem', marginBottom: '2rem' }}>
          Aggregate your Codeforces, LeetCode, and CodeChef ratings, track contest consistency,
          collaborate with mentors, and train with a Groq-powered AI DSA Coach.
        </p>
        <div style={{ display: 'flex', gap: '1rem', justifyContent: 'center', flexWrap: 'wrap' }}>
          {user ? (
            <Link to={user.role === 'mentor' ? '/mentor' : '/dashboard'} className="btn btn-primary">
              Go to {user.role === 'mentor' ? 'Mentor Command' : 'Dashboard'}
            </Link>
          ) : (
            <>
              <Link to="/register" className="btn btn-primary">Get Started as Student</Link>
              <Link to="/login" className="btn btn-outline">Sign In</Link>
              <Link to="/mentor-register" className="btn btn-outline">Mentor Portal</Link>
            </>
          )}
        </div>
      </div>

      <div className="grid grid-4">
        <div className="card">
          <BarChart3 size={26} color="var(--accent)" style={{ marginBottom: '0.75rem' }} />
          <h3 style={{ marginBottom: '0.4rem' }}>Unified Analytics</h3>
          <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>
            Cross-platform ratings, composite skill index, and consistency tracking in one dashboard.
          </p>
        </div>
        <div className="card">
          <Zap size={26} color="var(--warning)" style={{ marginBottom: '0.75rem' }} />
          <h3 style={{ marginBottom: '0.4rem' }}>Live Platform Sync</h3>
          <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>
            Sync Codeforces REST API, LeetCode GraphQL, and CodeChef profiles in one click.
          </p>
        </div>
        <div className="card">
          <Bot size={26} color="var(--primary)" style={{ marginBottom: '0.75rem' }} />
          <h3 style={{ marginBottom: '0.4rem' }}>Groq AI Coach</h3>
          <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>
            Qwen 3.8 27B & Llama 3.3 70B coaching with complexity analysis and 7-day practice plans.
          </p>
        </div>
        <div className="card">
          <ShieldCheck size={26} color="var(--success)" style={{ marginBottom: '0.75rem' }} />
          <h3 style={{ marginBottom: '0.4rem' }}>Mentor Command</h3>
          <p style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>
            Role-based access control, student invitations, guidance notes, and target goals.
          </p>
        </div>
      </div>
    </div>
  );
}
