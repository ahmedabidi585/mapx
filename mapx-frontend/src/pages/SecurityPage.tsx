import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { KeyRound, LogOut, ShieldCheck } from 'lucide-react';
import { post } from '../api';
import { useAuth } from '../context/AuthContext';
import { Alert, Button, Card, Label } from '../components/ui';

export function SecurityPage() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const changePassword = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setNotice(null);
    if (password !== passwordConfirmation) {
      setError('New password and confirmation do not match.');
      return;
    }
    setBusy(true);
    try {
      const res = await post<{ message: string }>('/auth/change-password', {
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      });
      setNotice(res.message);
      setCurrentPassword('');
      setPassword('');
      setPasswordConfirmation('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Unable to update password.');
    } finally {
      setBusy(false);
    }
  };

  const revokeAll = async () => {
    setBusy(true);
    setError(null);
    try {
      await post('/auth/logout-all');
      await logout();
      navigate('/login');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Unable to revoke sessions.');
      setBusy(false);
    }
  };

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">ACCOUNT SECURITY</span>
          <h1>Security &amp; Sessions</h1>
          <p className="muted">
            Manage your password and active authentication tokens for <strong>{user?.email}</strong>.
          </p>
        </div>
      </div>

      <Alert kind="error" message={error} />
      <Alert kind="success" message={notice} />

      <div className="two-col">
        <Card>
          <div className="card-head">
            <h3><KeyRound size={18} /> Change Password</h3>
          </div>
          <p className="muted small" style={{ marginBottom: 14 }}>
            Minimum 8 characters with both letters and numbers. Changing your password immediately revokes all other active sessions.
          </p>
          <form onSubmit={changePassword} className="stack">
            <div>
              <Label>Current password</Label>
              <input
                type="password"
                required
                autoComplete="current-password"
                value={currentPassword}
                onChange={(e) => setCurrentPassword(e.target.value)}
              />
            </div>
            <div>
              <Label>New password</Label>
              <input
                type="password"
                required
                minLength={8}
                autoComplete="new-password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
              />
            </div>
            <div>
              <Label>Confirm new password</Label>
              <input
                type="password"
                required
                minLength={8}
                autoComplete="new-password"
                value={passwordConfirmation}
                onChange={(e) => setPasswordConfirmation(e.target.value)}
              />
            </div>
            <Button type="submit" disabled={busy}>
              {busy ? 'Updating…' : 'Update Password'}
            </Button>
          </form>
        </Card>

        <Card>
          <div className="card-head">
            <h3><ShieldCheck size={18} /> Active Sessions &amp; Tokens</h3>
          </div>
          <p className="muted small" style={{ marginBottom: 14 }}>
            MAP X uses expiring Sanctum bearer tokens (hashed in the database) with automatic 24-hour expiration, strict role-based authorization, and brute-force rate limiting.
          </p>
          <p className="muted small" style={{ marginBottom: 18 }}>
            If you signed in on a shared phone or workshop PC, click below to immediately invalidate every active session across all devices.
          </p>
          <Button variant="danger" disabled={busy} onClick={() => void revokeAll()}>
            <LogOut size={16} /> Sign out from all devices
          </Button>
        </Card>
      </div>
    </div>
  );
}
