import { useEffect, useState } from 'react';
import { apiFetch } from '../api';
import { Bot, Send, Settings, RotateCw, CheckSquare, Square } from 'lucide-react';

export default function AICoach() {
  const [conversations, setConversations] = useState([]);
  const [plans, setPlans] = useState([]);
  const [activeConvId, setActiveConvId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [input, setInput] = useState('');
  const [models, setModels] = useState([]);
  const [selectedModel, setSelectedModel] = useState('qwen/qwen3.8-27b');
  const [personalKey, setPersonalKey] = useState(() => localStorage.getItem('groq_personal_key') || '');
  const [showModal, setShowModal] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const loadData = () => {
    apiFetch('/ai/conversations/').then((d) => {
      setConversations(d.conversations);
      setPlans(d.practice_plans);
      if (d.conversations.length && !activeConvId) {
        setActiveConvId(d.conversations[0].id);
        setMessages(d.conversations[0].messages || []);
      }
    });
    apiFetch('/ai/models/').then((d) => {
      setModels(d.models);
      if (d.default_model) setSelectedModel(d.default_model);
    });
  };

  useEffect(() => { loadData(); }, []);

  const selectConv = (conv) => {
    setActiveConvId(conv.id);
    setMessages(conv.messages || []);
    setError('');
  };

  const newChat = () => {
    setActiveConvId(null);
    setMessages([]);
    setError('');
  };

  const sendMessage = async (textToSend) => {
    const prompt = (textToSend ?? input).trim();
    if (!prompt) return;
    setError('');
    setLoading(true);
    if (!textToSend) setInput('');

    try {
      const data = await apiFetch('/ai/chat/', {
        method: 'POST',
        body: JSON.stringify({
          conversation_id: activeConvId,
          message: prompt,
          model: selectedModel,
          api_key: personalKey || undefined,
        }),
      });
      setActiveConvId(data.conversation_id);
      setMessages((prev) => [...prev, data.user_message, data.assistant_message]);
      loadData();
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  const toggleTask = async (taskId) => {
    await apiFetch(`/ai/tasks/${taskId}/toggle/`, { method: 'POST' });
    loadData();
  };

  const saveKey = () => {
    localStorage.setItem('groq_personal_key', personalKey);
    setShowModal(false);
  };

  return (
    <div className="container">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '1rem', flexWrap: 'wrap', gap: '0.75rem' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: '0.6rem' }}>
          <Bot size={26} color="var(--accent)" />
          <h1 style={{ fontSize: '1.6rem', fontWeight: 800 }}>AI Competitive Programming Coach</h1>
        </div>
        <div style={{ display: 'flex', gap: '0.5rem' }}>
          <button onClick={newChat} className="btn btn-outline">+ New Chat</button>
          <button onClick={() => setShowModal(true)} className="btn btn-outline"><Settings size={15} /> AI Model & Key</button>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: '260px 1fr', gap: '1.25rem' }}>
        <div style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
          <div className="card">
            <h4 style={{ marginBottom: '0.6rem', color: 'var(--text-muted)', fontSize: '0.82rem', textTransform: 'uppercase' }}>Conversations</h4>
            {conversations.length === 0 ? (
              <p style={{ fontSize: '0.85rem', color: 'var(--text-muted)' }}>No chats yet.</p>
            ) : (
              conversations.map((c) => (
                <div
                  key={c.id}
                  onClick={() => selectConv(c)}
                  style={{
                    padding: '0.5rem 0.65rem',
                    borderRadius: 8,
                    cursor: 'pointer',
                    marginBottom: '0.25rem',
                    background: c.id === activeConvId ? 'rgba(99, 102, 241, 0.18)' : 'transparent',
                    fontSize: '0.88rem',
                  }}
                >
                  {c.title}
                </div>
              ))
            )}
          </div>

          {plans.length > 0 && (
            <div className="card">
              <h4 style={{ marginBottom: '0.6rem', color: 'var(--text-muted)', fontSize: '0.82rem', textTransform: 'uppercase' }}>7-Day Practice Plan</h4>
              {plans[0].tasks.map((t) => (
                <div
                  key={t.id}
                  onClick={() => toggleTask(t.id)}
                  style={{ display: 'flex', gap: '0.5rem', alignItems: 'flex-start', padding: '0.35rem 0', cursor: 'pointer', fontSize: '0.83rem' }}
                >
                  {t.is_completed ? <CheckSquare size={15} color="var(--success)" /> : <Square size={15} />}
                  <span style={{ textDecoration: t.is_completed ? 'line-through' : 'none', color: t.is_completed ? 'var(--text-muted)' : 'var(--text)' }}>
                    <strong>Day {t.day_number}:</strong> {t.task_description}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="card" style={{ display: 'flex', flexDirection: 'column', minHeight: '65vh' }}>
          <div style={{ flex: 1, overflowY: 'auto', marginBottom: '1rem', display: 'flex', flexDirection: 'column', gap: '0.85rem' }}>
            {messages.length === 0 && (
              <div style={{ textAlign: 'center', color: 'var(--text-muted)', marginTop: '3rem' }}>
                <p style={{ marginBottom: '0.75rem' }}>Ask any DSA, complexity, or competitive programming question — or request a 7-day practice plan.</p>
                <div style={{ display: 'flex', gap: '0.5rem', justifyContent: 'center', flexWrap: 'wrap' }}>
                  <button className="btn btn-outline" onClick={() => sendMessage('What is the time complexity of BFS?')}>Time complexity of BFS?</button>
                  <button className="btn btn-outline" onClick={() => sendMessage('Analyze my profile and create a 7-day practice plan')}>7-Day Practice Plan</button>
                </div>
              </div>
            )}
            {messages.map((m) => (
              <div
                key={m.id}
                style={{
                  alignSelf: m.role === 'user' ? 'flex-end' : 'flex-start',
                  maxWidth: '82%',
                  padding: '0.85rem 1.05rem',
                  borderRadius: 12,
                  background: m.role === 'user' ? 'var(--primary)' : 'var(--bg-elevated)',
                  border: m.role === 'user' ? 'none' : '1px solid var(--border)',
                  whiteSpace: 'pre-wrap',
                  fontSize: '0.92rem',
                }}
              >
                {m.content}
              </div>
            ))}
            {loading && <div style={{ color: 'var(--text-muted)', fontSize: '0.9rem' }}>Thinking with {selectedModel}...</div>}
          </div>

          {error && (
            <div className="alert alert-error" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <span>{error}</span>
              <button onClick={() => sendMessage(input || 'Retry')} className="btn btn-outline" style={{ padding: '0.3rem 0.65rem' }}>
                <RotateCw size={14} /> Retry
              </button>
            </div>
          )}

          <form onSubmit={(e) => { e.preventDefault(); sendMessage(); }} style={{ display: 'flex', gap: '0.6rem' }}>
            <input
              className="input"
              placeholder="Ask about algorithms, DP, graphs, or your CP profile..."
              value={input}
              onChange={(e) => setInput(e.target.value)}
              disabled={loading}
            />
            <button className="btn btn-primary" disabled={loading || !input.trim()}>
              <Send size={16} /> Send
            </button>
          </form>
        </div>
      </div>

      {showModal && (
        <div style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.6)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 100 }}>
          <div className="card" style={{ width: '100%', maxWidth: 460 }}>
            <h3 style={{ marginBottom: '1rem' }}>AI Model & Groq API Key</h3>
            <div className="form-group">
              <label className="form-label">Active Model</label>
              <select className="select" value={selectedModel} onChange={(e) => setSelectedModel(e.target.value)}>
                {models.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
              </select>
            </div>
            <div className="form-group">
              <label className="form-label">Personal Groq API Key (optional, overrides server key)</label>
              <input className="input" type="password" placeholder="gsk_..." value={personalKey} onChange={(e) => setPersonalKey(e.target.value)} />
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '0.6rem' }}>
              <button className="btn btn-outline" onClick={() => setShowModal(false)}>Cancel</button>
              <button className="btn btn-primary" onClick={saveKey}>Save</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
