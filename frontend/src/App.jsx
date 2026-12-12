import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth } from './context/AuthContext';
import Navbar from './components/Navbar';
import Landing from './pages/Landing';
import Login from './pages/Login';
import Register from './pages/Register';
import MentorRegister from './pages/MentorRegister';
import Dashboard from './pages/Dashboard';
import Platforms from './pages/Platforms';
import Contests from './pages/Contests';
import Problems from './pages/Problems';
import AICoach from './pages/AICoach';
import MentorDashboard from './pages/MentorDashboard';
import MentorStudentDetail from './pages/MentorStudentDetail';

function ProtectedRoute({ children, role }) {
  const { user, loading } = useAuth();
  if (loading) return <div className="container"><p>Loading...</p></div>;
  if (!user) return <Navigate to="/login" replace />;
  if (role && user.role !== role) return <Navigate to={user.role === 'mentor' ? '/mentor' : '/dashboard'} replace />;
  return children;
}

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Navbar />
        <Routes>
          <Route path="/" element={<Landing />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route path="/mentor-register" element={<MentorRegister />} />

          <Route path="/dashboard" element={<ProtectedRoute role="student"><Dashboard /></ProtectedRoute>} />
          <Route path="/platforms" element={<ProtectedRoute role="student"><Platforms /></ProtectedRoute>} />
          <Route path="/contests" element={<ProtectedRoute role="student"><Contests /></ProtectedRoute>} />
          <Route path="/problems" element={<ProtectedRoute role="student"><Problems /></ProtectedRoute>} />
          <Route path="/ai-coach" element={<ProtectedRoute><AICoach /></ProtectedRoute>} />

          <Route path="/mentor" element={<ProtectedRoute role="mentor"><MentorDashboard /></ProtectedRoute>} />
          <Route path="/mentor/students/:id" element={<ProtectedRoute role="mentor"><MentorStudentDetail /></ProtectedRoute>} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  );
}
