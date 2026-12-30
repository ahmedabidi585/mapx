import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Alert, Button, Card, formatDate } from '../components/ui';
import { get, post } from '../api';
import { TokenIcon } from '../components/TokenIcon';
import type { TokenPurchase } from '../types';

/** Development-only hosted checkout simulation.
 *  Confirming invokes the backend's signed webhook handler — the frontend never credits tokens itself.
 */
export function MockCheckoutPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [purchase, setPurchase] = useState<TokenPurchase | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!id) return;
    void get<{ data: TokenPurchase }>(`/token-purchases/${id}`)
      .then((r) => setPurchase(r.data))
      .catch((e) => setError(e instanceof Error ? e.message : 'Unable to load checkout'));
  }, [id]);

  const complete = async (success: boolean) => {
    if (!purchase) return;
    setBusy(true);
    setError(null);
    try {
      await post(`/token-purchases/${purchase.id}/mock-complete`, { success });
      navigate('/wallet?purchase_completed=1');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Payment confirmation failed');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="narrow-page">
      <Card className="checkout-card">
        <div className="checkout-banner">SANDBOX / MOCK PAYMENT PROVIDER</div>
        <h1>MAP X Token Checkout</h1>
        {error && <Alert message={error} />}
        {!purchase ? (
          <p className="muted">Loading payment details…</p>
        ) : (
          <>
            <div className="checkout-summary">
              <div><span>Package</span><strong>{purchase.package?.name ?? 'Token package'}</strong></div>
              <div><span>Payment reference</span><code>{purchase.payment_reference}</code></div>
              <div><span>Amount due</span><strong>{purchase.price} {purchase.currency}</strong></div>
              <div><span>Tokens to receive</span><strong className="red-text"><TokenIcon size={18} /> {purchase.total_tokens.toLocaleString()}</strong></div>
              <div><span>Status</span><strong>{purchase.status}</strong></div>
              <div><span>Created</span><span>{formatDate(purchase.created_at)}</span></div>
            </div>
            <p className="muted small">
              In production, this screen is hosted by the licensed Tunisian or international payment provider.
              The server verifies the signed callback before credits are added to your wallet.
            </p>
            {purchase.status === 'PENDING' ? (
              <div className="row-actions">
                <Button disabled={busy} onClick={() => void complete(true)}>Simulate successful payment</Button>
                <Button variant="secondary" disabled={busy} onClick={() => void complete(false)}>Simulate declined payment</Button>
              </div>
            ) : (
              <div className="stack">
                <Alert kind={purchase.status === 'SUCCEEDED' ? 'success' : 'error'} message={`Payment status: ${purchase.status}`} />
                <Link to="/wallet" className="btn btn-primary">Back to wallet</Link>
              </div>
            )}
            <div style={{ marginTop: 18 }}>
              <Link to="/wallet" className="link">Cancel and return to wallet</Link>
            </div>
          </>
        )}
      </Card>
    </div>
  );
}
