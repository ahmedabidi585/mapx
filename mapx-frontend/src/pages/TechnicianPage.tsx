import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Wrench } from 'lucide-react';
import { get, post } from '../api';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Badge, Button, Card, EmptyState, formatDate, Label } from '../components/ui';
import type { Order, Paginated } from '../types';

export function TechnicianPage() {
  const { user, refreshWallet } = useAuth();
  const [orders, setOrders] = useState<Order[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [infoText, setInfoText] = useState('');

  const load = useCallback(async () => {
    const result = await get<Paginated<Order>>('/orders?per_page=50');
    setOrders(result.data);
  }, []);

  useEffect(() => {
    void load().catch((e) => setError(e instanceof Error ? e.message : 'Unable to load assigned orders'));
  }, [load]);

  const act = async (id: number, action: string, body?: unknown) => {
    setBusyId(id);
    setError(null);
    setNotice(null);
    try {
      await post(`/orders/${id}/${action}`, body);
      await load();
      await refreshWallet();
      setNotice(`Order #${id} updated.`);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Action failed');
    } finally {
      setBusyId(null);
    }
  };

  const active = orders.filter((o) => ['ASSIGNED', 'PROCESSING'].includes(o.status));
  const done = orders.filter((o) => !['ASSIGNED', 'PROCESSING'].includes(o.status));

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">TECHNICIAN WORKSPACE</span>
          <h1>Assigned Calibrations</h1>
          <p className="muted">
            Process and complete assigned orders. Technicians cannot purchase tokens, alter wallets, or change prices.
          </p>
        </div>
        <span className="token-pill">
          <TokenIcon size={17} /> Token cost visibility: {user?.can_view_token_cost ? 'Enabled' : 'Hidden'}
        </span>
      </div>
      <Alert message={error} />
      <Alert kind="success" message={notice} />

      <Card>
        <div className="card-head"><h3><Wrench size={18} /> Active queue ({active.length})</h3></div>
        {active.length === 0 ? (
          <EmptyState title="No active assignments" />
        ) : (
          <div className="stack">
            {active.map((o) => (
              <div key={o.id} className="tech-order">
                <div className="order-head">
                  <div>
                    <span className="order-id">ORDER #{o.id}</span>
                    <h4>{o.service?.name ?? o.customQuotation?.service_name ?? 'Custom service'}</h4>
                    <p className="muted small">{o.user?.name} · {o.vehicle_info ?? 'No vehicle info'} · {formatDate(o.created_at)}</p>
                  </div>
                  <div className="order-badges">
                    <Badge value={o.status} />
                    {o.can_see_token_cost && <span className="token-pill"><TokenIcon size={15} /> {o.token_cost} tokens</span>}
                  </div>
                </div>
                {o.notes && <p className="order-notes">{o.notes}</p>}
                <div className="row-actions">
                  <Link to={`/orders/${o.id}`} className="btn btn-primary btn-sm">
                    Open &amp; Deliver File <ArrowRight size={14} />
                  </Link>
                  {o.status === 'ASSIGNED' && (
                    <Button variant="secondary" disabled={busyId === o.id} onClick={() => void act(o.id, 'start-processing')}>
                      Start processing
                    </Button>
                  )}
                </div>
                <div className="inline-form" style={{ marginTop: 12 }}>
                  <Label>Request information</Label>
                  <input value={infoText} onChange={(e) => setInfoText(e.target.value)} placeholder="e.g. Please upload the latest ECU dump" />
                  <Button variant="ghost" disabled={busyId === o.id || !infoText.trim()} onClick={() => void act(o.id, 'request-information', { message: infoText }).then(() => setInfoText(''))}>
                    Send request
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )}
      </Card>

      <Card>
        <div className="card-head"><h3>Recently finished ({done.length})</h3></div>
        {done.length === 0 ? <EmptyState title="No completed orders" /> : (
          <div className="table-wrap">
            <table>
              <thead><tr><th>#</th><th>Service</th><th>Status</th><th>Date</th></tr></thead>
              <tbody>
                {done.map((o) => (
                  <tr key={o.id}><td><Link to={`/orders/${o.id}`} className="link">#{o.id}</Link></td><td>{o.service?.name ?? 'Custom'}</td><td><Badge value={o.status} /></td><td>{formatDate(o.created_at)}</td></tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </div>
  );
}
