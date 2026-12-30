import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Button, Card, Label } from '../components/ui';

export function LoginPage() {
  const { login, register } = useAuth();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [mode, setMode] = useState<'login' | 'register'>(
    params.get('mode') === 'register' ? 'register' : 'login',
  );
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    setMode(params.get('mode') === 'register' ? 'register' : 'login');
  }, [params]);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      if (mode === 'login') await login(email, password);
      else await register(name, email, password);
      navigate('/dashboard');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Authentication failed');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="auth-page">
      <div className="auth-hero">
        <Link to="/" className="auth-back-link">
          <ArrowLeft size={16} /> Back to MAP X homepage
        </Link>
        <div className="brand-mark large">MAP<span>X</span></div>
        <h1>Precision tuning, powered by MAP X Tokens.</h1>
        <p>
          Purchase token packages, reserve tokens when you place an order, upload your original ECU file securely,
          and only pay permanently when your calibrated file is delivered.
        </p>
        <div className="auth-perks">
          <div><TokenIcon size={26} /> Instant wallet on signup</div>
          <div><TokenIcon size={26} /> Private MinIO ECU file exchange</div>
          <div><TokenIcon size={26} /> Reserved balance protection</div>
        </div>
      </div>

      <Card className="auth-card">
        <div className="auth-tabs">
          <button type="button" className={mode === 'login' ? 'active' : ''} onClick={() => { setMode('login'); setError(null); }}>
            Sign in
          </button>
          <button type="button" className={mode === 'register' ? 'active' : ''} onClick={() => { setMode('register'); setError(null); }}>
            Create account
          </button>
        </div>
        <h2>{mode === 'login' ? 'Welcome back' : 'Join MAP X'}</h2>
        <p className="muted">
          {mode === 'login'
            ? 'Sign in to view your token wallet and orders.'
            : 'Your token wallet is created automatically with 0 tokens.'}
        </p>
        <Alert message={error} />
        <form onSubmit={submit} className="stack">
          {mode === 'register' && (
            <div>
              <Label>Full name</Label>
              <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="Your name" />
            </div>
          )}
          <div>
            <Label>Email</Label>
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@example.com" />
          </div>
          <div>
            <Label>Password</Label>
            <input required type="password" minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} placeholder="At least 8 characters" />
          </div>
          <Button type="submit" disabled={busy}>
            {busy ? 'Please wait…' : mode === 'login' ? 'Sign in' : 'Create account'}
          </Button>
        </form>
        <div className="demo-hint">
          Demo accounts: <code>admin@mapx.tn</code>, <code>technician@mapx.tn</code>, <code>customer@mapx.tn</code> — password <code>password</code>
        </div>
      </Card>
    </div>
  );
}
