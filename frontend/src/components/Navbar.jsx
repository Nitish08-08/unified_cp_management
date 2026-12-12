import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { Moon, Sun, LogOut, Terminal } from 'lucide-react';
import { useState } from 'react';

export default function Navbar() {
  const { user, logout } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [theme, setTheme] = useState(() => document.documentElement.getAttribute('data-theme') || 'dark');

  const toggleTheme = () => {
    const next = theme === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    setTheme(next);
  };

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  const active = (path) => (location.pathname === path ? 'nav-link active' : 'nav-link');

  return (
    <nav className="navbar">
      <div className="navbar-inner">
        <Link to="/" className="brand">
          <span className="brand-badge"><Terminal size={16} style={{ verticalAlign: 'middle' }} /></span>
          <span>Unified CP</span>
        </Link>

        <div className="nav-links">
          {!user ? (
            <>
              <Link to="/login" className={active('/login')}>Sign In</Link>
              <Link to="/register" className={active('/register')}>Student Sign Up</Link>
              <Link to="/mentor-register" className={active('/mentor-register')}>Mentor Sign Up</Link>
            </>
          ) : user.role === 'mentor' ? (
            <>
              <Link to="/mentor" className={active('/mentor')}>Mentor Command</Link>
              <Link to="/ai-coach" className={active('/ai-coach')}>AI Coach</Link>
              <button onClick={handleLogout} className="btn btn-outline" style={{ padding: '0.4rem 0.75rem' }}>
                <LogOut size={15} /> Logout
              </button>
            </>
          ) : (
            <>
              <Link to="/dashboard" className={active('/dashboard')}>Dashboard</Link>
              <Link to="/platforms" className={active('/platforms')}>Platforms</Link>
              <Link to="/contests" className={active('/contests')}>Contests</Link>
              <Link to="/problems" className={active('/problems')}>Problems</Link>
              <Link to="/ai-coach" className={active('/ai-coach')}>AI Coach</Link>
              <button onClick={handleLogout} className="btn btn-outline" style={{ padding: '0.4rem 0.75rem' }}>
                <LogOut size={15} /> Logout
              </button>
            </>
          )}
          <button onClick={toggleTheme} className="btn btn-outline" style={{ padding: '0.4rem 0.65rem' }} title="Toggle theme">
            {theme === 'dark' ? <Sun size={16} /> : <Moon size={16} />}
          </button>
        </div>
      </div>
    </nav>
  );
}
