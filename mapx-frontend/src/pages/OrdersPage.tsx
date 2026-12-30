import { useCallback, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowRight, Download, FileCheck2, FileCode2, Plus, Search } from 'lucide-react';
import { download, get } from '../api';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Badge, Button, Card, EmptyState, formatDate } from '../components/ui';
import type { Order, Paginated } from '../types';

export function OrdersPage() {
  const { user } = useAuth();
  const [params] = useSearchParams();
  const [orders, setOrders] = useState<Order[]>([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    const qs = new URLSearchParams({ per_page: '50' });
    if (statusFilter) qs.set('status', statusFilter);
    if (search.trim()) qs.set('search', search.trim());
    const result = await get<Paginated<Order>>(`/orders?${qs.toString()}`);
    setOrders(result.data);
  }, [statusFilter, search]);

  useEffect(() => {
    void load().catch((e) => setError(e instanceof Error ? e.message : 'Unable to load orders'));
  }, [load]);

  const downloadResult = async (order: Order) => {
    setError(null);
    try {
      await download(`/orders/${order.id}/files/result`, order.result_filename ?? `order-${order.id}-result.bin`);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Download failed.');
    }
  };

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">ORDER TRACKING</span>
          <h1>{user?.role === 'customer' ? 'My Orders' : 'Orders'}</h1>
          <p className="muted">
            Track order status, manage secure ECU file exchanges, and download processed results.
          </p>
        </div>
        {user?.role === 'customer' && (
          <Link to="/order/new" className="btn btn-primary"><Plus size={16} /> New Order</Link>
        )}
      </div>

      <Alert message={error} />

      <div className="orders-toolbar">
        <div className="search-input-wrap">
          <Search size={16} />
          <input
            placeholder="Search by vehicle, ECU, filename, or customer…"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <select value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} style={{ width: 180 }}>
          <option value="">All statuses</option>
          <option value="PENDING">PENDING</option>
          <option value="ASSIGNED">ASSIGNED</option>
          <option value="PROCESSING">PROCESSING</option>
          <option value="COMPLETED">COMPLETED</option>
          <option value="REJECTED">REJECTED</option>
          <option value="CANCELLED">CANCELLED</option>
        </select>
      </div>

      {orders.length === 0 ? (
        <Card>
          <EmptyState
            title="No orders found"
            subtitle={user?.role === 'customer' ? 'Submit your first ECU calibration order to get started.' : 'New customer orders will appear here automatically.'}
          />
        </Card>
      ) : (
        <div className="stack">
          {orders.map((o) => {
            const highlighted = String(o.id) === params.get('highlight');
            return (
              <Card key={o.id} className={highlighted ? 'highlighted' : ''}>
                <div className="order-head">
                  <div>
                    <span className="order-id">ORDER #{o.id}</span>
                    <h3>{o.service?.name ?? o.customQuotation?.service_name ?? 'Custom service'}</h3>
                    <p className="muted small">
                      {o.user?.name ?? 'Customer'} · {formatDate(o.created_at)}
                      {o.vehicle_info ? ` · ${o.vehicle_info}` : ''}
                      {o.ecu_type ? ` · ${o.ecu_type}` : ''}
                    </p>
                  </div>
                  <div className="order-badges">
                    <Badge value={o.status} />
                    <Badge value={o.payment_status} />
                    {o.can_see_token_cost && (
                      <span className="token-pill"><TokenIcon size={15} /> {o.token_cost} tokens</span>
                    )}
                  </div>
                </div>

                <div className="order-file-chips">
                  <span className={`file-chip ${o.has_original_file ? 'present' : ''}`}>
                    <FileCode2 size={14} />
                    {o.has_original_file ? (o.original_filename ?? 'Original uploaded') : 'No original file'}
                  </span>
                  <span className={`file-chip ${o.has_result_file ? 'ready' : ''}`}>
                    <FileCheck2 size={14} />
                    {o.has_result_file ? (o.result_filename ?? 'Result ready') : 'Result pending'}
                  </span>
                  {o.technician && (
                    <span className="file-chip">Assigned: {o.technician.name}</span>
                  )}
                </div>

                {o.rejection_reason && <Alert kind="error" message={`Rejection reason: ${o.rejection_reason}`} />}

                <div className="row-actions">
                  <Link to={`/orders/${o.id}`} className="btn btn-primary btn-sm">
                    {user?.role === 'admin' ? 'Manage & Deliver' : 'View Details'} <ArrowRight size={14} />
                  </Link>
                  {o.status === 'COMPLETED' && o.has_result_file && (
                    <Button variant="secondary" className="btn-sm" onClick={() => void downloadResult(o)}>
                      <Download size={14} /> Download Result
                    </Button>
                  )}
                </div>
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
