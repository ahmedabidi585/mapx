import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Coins, Package, ShoppingBag } from 'lucide-react';
import { get } from '../api';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Badge, Card, EmptyState, formatDate } from '../components/ui';
import type { Order, Paginated } from '../types';

export function DashboardPage() {
  const { user, wallet } = useAuth();
  const [orders, setOrders] = useState<Order[]>([]);

  useEffect(() => {
    void get<Paginated<Order>>('/orders?per_page=5').then((r) => setOrders(r.data)).catch(() => {});
  }, []);

  if (!user) return null;

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">MAP X PLATFORM</span>
          <h1>Welcome, {user.name}</h1>
          <p className="muted">Your calibration activity and token balance at a glance.</p>
        </div>
        {user.role === 'customer' && (
          <Link to="/order/new" className="btn btn-primary">Start a new order <ArrowRight size={16} /></Link>
        )}
      </div>

      <div className="stat-grid">
        <Card className="wallet-hero">
          <div className="stat-label"><TokenIcon size={20} /> Available tokens</div>
          <div className="wallet-hero-number">{wallet?.balance.toLocaleString() ?? 0}</div>
          <div className="wallet-hero-sub">Reserved: {wallet?.reserved_balance.toLocaleString() ?? 0} · Total purchased: {wallet?.total_purchased.toLocaleString() ?? 0}</div>
          {user.role === 'customer' && (
            <Link to="/wallet" className="btn btn-light">Buy tokens <ArrowRight size={15} /></Link>
          )}
        </Card>
        <Card>
          <div className="stat-label"><Package size={18} /> Total spent</div>
          <div className="stat-number">{wallet?.total_spent.toLocaleString() ?? 0}</div>
          <p className="muted small">Tokens permanently debited on completed calibrations.</p>
        </Card>
        <Card>
          <div className="stat-label"><ShoppingBag size={18} /> Recent orders</div>
          <div className="stat-number">{orders.length}</div>
          <p className="muted small">Reserved tokens are released if an order is rejected or cancelled.</p>
        </Card>
      </div>

      <Card>
        <div className="card-head">
          <h3><Coins size={18} /> Recent orders</h3>
          <Link to="/orders" className="link">View all</Link>
        </div>
        {orders.length === 0 ? (
          <EmptyState title="No orders yet" subtitle="Create your first order to reserve tokens." />
        ) : (
          <div className="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>#</th><th>Service</th><th>Status</th><th>Payment</th>
                  {user.role !== 'technician' && <th>Tokens</th>}
                  <th>Created</th>
                </tr>
              </thead>
              <tbody>
                {orders.map((o) => (
                  <tr key={o.id}>
                    <td><Link to={`/orders/${o.id}`} className="link">#{o.id}</Link></td>
                    <td><Link to={`/orders/${o.id}`}>{o.service?.name ?? o.customQuotation?.service_name ?? 'Custom service'}</Link></td>
                    <td><Badge value={o.status} /></td>
                    <td><Badge value={o.payment_status} /></td>
                    {user.role !== 'technician' && <td><TokenIcon size={16} /> {o.token_cost ?? '—'}</td>}
                    <td>{formatDate(o.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </div>
  );
}
