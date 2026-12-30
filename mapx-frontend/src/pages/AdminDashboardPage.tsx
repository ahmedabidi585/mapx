import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Download, Plus, Search, ShieldCheck, SlidersHorizontal, Wallet } from 'lucide-react';
import { del, download, get, idempotencyKey, post, put } from '../api';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Badge, Button, Card, EmptyState, formatDate, Label } from '../components/ui';
import type {
  AdminStats, AuditLog, Order, Paginated, Service, TokenPackage, TokenPurchase,
  TransactionType, Wallet as WalletModel, WalletTransaction,
} from '../types';

interface DashboardResponse {
  stats: AdminStats;
  pending_payments: TokenPurchase[];
  recent_transactions: WalletTransaction[];
  recent_audit_logs: AuditLog[];
}

const TYPES = ['PURCHASE', 'RESERVATION', 'DEBIT', 'RELEASE', 'REFUND', 'ADMIN_CREDIT', 'ADMIN_DEBIT', 'BONUS'];

export function AdminDashboardPage() {
  const { refreshWallet } = useAuth();
  const [dashboard, setDashboard] = useState<DashboardResponse | null>(null);
  const [packages, setPackages] = useState<Paginated<TokenPackage> | null>(null);
  const [services, setServices] = useState<Service[]>([]);
  const [wallets, setWallets] = useState<Paginated<WalletModel> | null>(null);
  const [walletSearch, setWalletSearch] = useState('');
  const [transactions, setTransactions] = useState<Paginated<WalletTransaction> | null>(null);
  const [txType, setTxType] = useState<'' | TransactionType>('');
  const [txSearch, setTxSearch] = useState('');
  const [tab, setTab] = useState<'overview' | 'orders' | 'packages' | 'services' | 'wallets' | 'transactions' | 'audit'>('overview');
  const [orders, setOrders] = useState<Paginated<Order> | null>(null);
  const [auditLogs, setAuditLogs] = useState<Paginated<AuditLog> | null>(null);
  const [pending, setPending] = useState<Paginated<TokenPurchase> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  // Forms
  const [pkgForm, setPkgForm] = useState({ name: '', price: '100', token_amount: '100', bonus_tokens: '0', description: '' });
  const [adjustForm, setAdjustForm] = useState({
    walletId: 0, type: 'ADMIN_CREDIT', amount: '10', reason: '', approved: false,
  });
  const [priceEdits, setPriceEdits] = useState<Record<number, string>>({});

  const load = useCallback(async () => {
    const txParams = new URLSearchParams();
    if (txType) txParams.set('type', txType);
    if (txSearch) txParams.set('search', txSearch);
    const [dash, ords, pkgs, svc, w, tx, logs, pend] = await Promise.all([
      get<DashboardResponse>('/admin/dashboard'),
      get<Paginated<Order>>('/orders?per_page=30'),
      get<Paginated<TokenPackage>>('/admin/token-packages'),
      get<{ data: Service[] }>('/admin/services'),
      get<Paginated<WalletModel>>(`/admin/wallets${walletSearch ? `?search=${encodeURIComponent(walletSearch)}` : ''}`),
      get<Paginated<WalletTransaction>>(`/admin/token-transactions${txParams.size ? `?${txParams.toString()}` : ''}`),
      get<Paginated<AuditLog>>('/admin/audit-logs'),
      get<Paginated<TokenPurchase>>('/admin/pending-payments'),
    ]);
    setDashboard(dash);
    setOrders(ords);
    setPackages(pkgs);
    setServices(svc.data);
    setWallets(w);
    setTransactions(tx);
    setAuditLogs(logs);
    setPending(pend);
    setPriceEdits(Object.fromEntries(svc.data.map((s) => [s.id, String(s.token_price)])));
  }, [txType, txSearch, walletSearch]);

  useEffect(() => {
    void load().catch((e) => setError(e instanceof Error ? e.message : 'Unable to load admin data'));
  }, [load]);

  const run = async (fn: () => Promise<unknown>, success: string) => {
    setError(null);
    setNotice(null);
    try {
      await fn();
      await Promise.all([load(), refreshWallet()]);
      setNotice(success);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Action failed');
    }
  };

  const createPackage = (e: FormEvent) => {
    e.preventDefault();
    void run(() => post('/admin/token-packages', {
      name: pkgForm.name,
      description: pkgForm.description || null,
      price: Number(pkgForm.price),
      token_amount: Number(pkgForm.token_amount),
      bonus_tokens: Number(pkgForm.bonus_tokens),
    }), 'Package created.').then(() => setPkgForm({ name: '', price: '100', token_amount: '100', bonus_tokens: '0', description: '' }));
  };

  const togglePackage = (p: TokenPackage) => {
    void run(() => put(`/admin/token-packages/${p.id}`, { is_active: !p.is_active }), `Package ${p.is_active ? 'disabled' : 'activated'}.`);
  };

  const deletePackage = (p: TokenPackage) => {
    void run(() => del(`/admin/token-packages/${p.id}`), 'Package disabled.');
  };

  const savePrice = (s: Service) => {
    void run(() => put(`/admin/services/${s.id}`, { token_price: Number(priceEdits[s.id]) }), `Price for ${s.name} updated.`);
  };

  const toggleService = (s: Service) => {
    void run(() => put(`/admin/services/${s.id}`, { is_active: !s.is_active }), `Service ${s.is_active ? 'deactivated' : 'activated'}.`);
  };

  const adjustWallet = (e: FormEvent) => {
    e.preventDefault();
    void run(() => post(`/admin/wallets/${adjustForm.walletId}/adjust`, {
      type: adjustForm.type,
      amount: Number(adjustForm.amount),
      reason: adjustForm.reason,
      approved: adjustForm.approved,
      idempotency_key: idempotencyKey('adjust'),
    }), 'Wallet adjustment recorded and audited.').then(() => setAdjustForm({ ...adjustForm, reason: '', approved: false }));
  };

  const exportCsv = () => {
    const params = new URLSearchParams({ format: 'csv' });
    if (txType) params.set('type', txType);
    if (txSearch) params.set('search', txSearch);
    void download(`/admin/token-transactions?${params.toString()}`, 'mapx-token-transactions.csv')
      .catch((e) => setError(e instanceof Error ? e.message : 'CSV export failed'));
  };

  const stats = dashboard?.stats;

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">MAP X ADMINISTRATION</span>
          <h1>Token Management</h1>
          <p className="muted">Revenue, packages, service pricing, wallet adjustments, and immutable transaction audit.</p>
        </div>
        <Button variant="secondary" onClick={exportCsv}><Download size={16} /> Export CSV</Button>
      </div>

      <Alert message={error} />
      <Alert kind="success" message={notice} />

      <div className="tabs-bar">
        {([
          ['overview', 'Overview'], ['orders', `Orders (${orders?.total ?? 0})`], ['packages', 'Packages'], ['services', 'Service prices'],
          ['wallets', 'Wallets'], ['transactions', 'Transactions'], ['audit', 'Audit log'],
        ] as const).map(([key, label]) => (
          <button key={key} type="button" className={tab === key ? 'active' : ''} onClick={() => setTab(key)}>{label}</button>
        ))}
      </div>

      {tab === 'orders' && (
        <Card>
          <div className="card-head">
            <h3>Customer ECU Orders ({orders?.total ?? 0})</h3>
            <Link to="/orders" className="link">Full orders view <ArrowRight size={14} /></Link>
          </div>
          {!orders?.data.length ? <EmptyState title="No orders yet" /> : (
            <div className="table-wrap"><table>
              <thead><tr><th>#</th><th>Customer</th><th>Vehicle / ECU</th><th>Service</th><th>Files</th><th>Status</th><th>Tokens</th><th>Action</th></tr></thead>
              <tbody>{orders.data.map((o) => (
                <tr key={o.id}>
                  <td><strong>#{o.id}</strong></td>
                  <td>{o.user?.name}<div className="muted small">{o.user?.email}</div></td>
                  <td>{o.vehicle_info ?? '—'}<div className="muted small">{o.ecu_type ?? ''}</div></td>
                  <td>{o.service?.name ?? o.customQuotation?.service_name ?? 'Custom'}</td>
                  <td>
                    <span className="small">{o.has_original_file ? 'Ori ✓' : 'Ori —'} · {o.has_result_file ? 'Res ✓' : 'Res —'}</span>
                  </td>
                  <td><Badge value={o.status} /></td>
                  <td>{o.token_cost ?? '—'}</td>
                  <td><Link to={`/orders/${o.id}`} className="link">Manage <ArrowRight size={13} /></Link></td>
                </tr>
              ))}</tbody>
            </table></div>
          )}
        </Card>
      )}

      {tab === 'overview' && stats && (
        <div className="stack-lg">
          <div className="stat-grid-4">
            <Card><div className="stat-label"><TokenIcon size={18} /> Tokens sold</div><div className="stat-number">{stats.total_tokens_sold.toLocaleString()}</div></Card>
            <Card><div className="stat-label">Tokens spent</div><div className="stat-number">{stats.total_tokens_spent.toLocaleString()}</div></Card>
            <Card><div className="stat-label">Tokens reserved</div><div className="stat-number">{stats.total_tokens_reserved.toLocaleString()}</div></Card>
            <Card><div className="stat-label">Tokens in wallets</div><div className="stat-number">{stats.total_tokens_in_wallets.toLocaleString()}</div></Card>
            <Card><div className="stat-label">Revenue</div><div className="stat-number">{stats.revenue} {stats.currency}</div></Card>
            <Card><div className="stat-label">Pending payments</div><div className="stat-number">{stats.pending_payments_count}</div></Card>
          </div>
          <div className="two-col">
            <Card>
              <div className="card-head"><h3>Most purchased packages</h3></div>
              {stats.most_purchased_packages.length === 0 ? <EmptyState title="No purchases yet" /> : (
                <div className="table-wrap"><table>
                  <thead><tr><th>Package</th><th>Purchases</th><th>Tokens sold</th></tr></thead>
                  <tbody>{stats.most_purchased_packages.map((p) => (
                    <tr key={p.id}><td>{p.name}</td><td>{p.purchases_count}</td><td>{p.tokens_sold}</td></tr>
                  ))}</tbody>
                </table></div>
              )}
            </Card>
            <Card>
              <div className="card-head"><h3>Most used services</h3></div>
              {stats.most_used_services.length === 0 ? <EmptyState title="No orders yet" /> : (
                <div className="table-wrap"><table>
                  <thead><tr><th>Service</th><th>Price</th><th>Orders</th><th>Tokens</th></tr></thead>
                  <tbody>{stats.most_used_services.map((s) => (
                    <tr key={s.id}><td>{s.name}</td><td>{s.token_price}</td><td>{s.orders_count}</td><td>{s.tokens_spent}</td></tr>
                  ))}</tbody>
                </table></div>
              )}
            </Card>
          </div>
          <Card>
            <div className="card-head"><h3>Pending payments ({pending?.total ?? 0})</h3></div>
            {!pending?.data.length ? <EmptyState title="No pending payments" /> : (
              <div className="table-wrap"><table>
                <thead><tr><th>Reference</th><th>Customer</th><th>Package</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>{pending.data.map((p) => (
                  <tr key={p.id}><td><code>{p.payment_reference}</code></td><td>{p.user?.email}</td><td>{p.package?.name}</td><td>{p.price} {p.currency}</td><td><Badge value={p.status} /></td></tr>
                ))}</tbody>
              </table></div>
            )}
          </Card>
        </div>
      )}

      {tab === 'packages' && (
        <div className="two-col">
          <Card>
            <div className="card-head"><h3><Plus size={18} /> Create token package</h3></div>
            <form onSubmit={createPackage} className="stack">
              <div><Label>Name</Label><input required value={pkgForm.name} onChange={(e) => setPkgForm({ ...pkgForm, name: e.target.value })} placeholder="e.g. Workshop" /></div>
              <div><Label>Description</Label><input value={pkgForm.description} onChange={(e) => setPkgForm({ ...pkgForm, description: e.target.value })} /></div>
              <div className="form-grid-3">
                <div><Label>Price (TND)</Label><input required type="number" min={0} value={pkgForm.price} onChange={(e) => setPkgForm({ ...pkgForm, price: e.target.value })} /></div>
                <div><Label>Tokens</Label><input required type="number" min={1} value={pkgForm.token_amount} onChange={(e) => setPkgForm({ ...pkgForm, token_amount: e.target.value })} /></div>
                <div><Label>Bonus tokens</Label><input required type="number" min={0} value={pkgForm.bonus_tokens} onChange={(e) => setPkgForm({ ...pkgForm, bonus_tokens: e.target.value })} /></div>
              </div>
              <Button type="submit">Create package</Button>
            </form>
          </Card>
          <Card>
            <div className="card-head"><h3>All packages ({packages?.total ?? 0})</h3></div>
            <div className="table-wrap"><table>
              <thead><tr><th>Name</th><th>Price</th><th>Tokens</th><th>Bonus</th><th>Active</th><th>Actions</th></tr></thead>
              <tbody>{(packages?.data ?? []).map((p) => (
                <tr key={p.id}>
                  <td><strong>{p.name}</strong></td><td>{p.price} {p.currency}</td><td>{p.token_amount}</td><td>+{p.bonus_tokens}</td>
                  <td><Badge value={p.is_active ? 'SUCCEEDED' : 'CANCELLED'} /></td>
                  <td className="nowrap">
                    <button className="link-btn" onClick={() => togglePackage(p)}>{p.is_active ? 'Disable' : 'Enable'}</button>
                    {' · '}
                    <button className="link-btn danger" onClick={() => deletePackage(p)}>Remove</button>
                  </td>
                </tr>
              ))}</tbody>
            </table></div>
          </Card>
        </div>
      )}

      {tab === 'services' && (
        <Card>
          <div className="card-head"><h3><SlidersHorizontal size={18} /> Service token pricing</h3><span className="muted small">Changes are recorded in the audit log.</span></div>
          <div className="table-wrap"><table>
            <thead><tr><th>Service</th><th>Category</th><th>Price (tokens)</th><th>Active</th><th>Actions</th></tr></thead>
            <tbody>{services.map((s) => (
              <tr key={s.id}>
                <td><strong>{s.name}</strong><div className="muted small">{s.description}</div></td>
                <td>{s.category ?? '—'}</td>
                <td><input type="number" min={0} value={priceEdits[s.id] ?? s.token_price} onChange={(e) => setPriceEdits({ ...priceEdits, [s.id]: e.target.value })} style={{ width: 90 }} /></td>
                <td><Badge value={s.is_active ? 'SUCCEEDED' : 'CANCELLED'} /></td>
                <td className="nowrap">
                  <button className="link-btn" onClick={() => savePrice(s)}>Save</button>
                  {' · '}
                  <button className="link-btn" onClick={() => toggleService(s)}>{s.is_active ? 'Deactivate' : 'Activate'}</button>
                </td>
              </tr>
            ))}</tbody>
          </table></div>
        </Card>
      )}

      {tab === 'wallets' && (
        <div className="two-col">
          <Card>
            <div className="card-head"><h3><Wallet size={18} /> Wallets ({wallets?.total ?? 0})</h3></div>
            <div className="filter-row" style={{ marginBottom: 12 }}>
              <Search size={15} />
              <input placeholder="Search by name or email…" value={walletSearch} onChange={(e) => setWalletSearch(e.target.value)} />
            </div>
            <div className="table-wrap"><table>
              <thead><tr><th>Customer</th><th>Balance</th><th>Reserved</th><th>Spent</th><th>Action</th></tr></thead>
              <tbody>{(wallets?.data ?? []).map((w) => (
                <tr key={w.id}>
                  <td><strong>{w.user?.name}</strong><div className="muted small">{w.user?.email}</div></td>
                  <td>{w.balance}</td><td>{w.reserved_balance}</td><td>{w.total_spent}</td>
                  <td><button className="link-btn" onClick={() => setAdjustForm({ ...adjustForm, walletId: w.id })}>Adjust</button></td>
                </tr>
              ))}</tbody>
            </table></div>
          </Card>
          <Card>
            <div className="card-head"><h3>Manual wallet adjustment</h3></div>
            <p className="muted small">Select a wallet from the list, then record a reason. Every adjustment creates a ledger entry and an audit log. Refunds of completed orders require explicit approval.</p>
            <form onSubmit={adjustWallet} className="stack">
              <div><Label>Wallet ID</Label><input required type="number" min={1} value={adjustForm.walletId || ''} onChange={(e) => setAdjustForm({ ...adjustForm, walletId: Number(e.target.value) })} /></div>
              <div className="form-grid-2">
                <div>
                  <Label>Type</Label>
                  <select value={adjustForm.type} onChange={(e) => setAdjustForm({ ...adjustForm, type: e.target.value })}>
                    <option value="ADMIN_CREDIT">Admin credit</option>
                    <option value="ADMIN_DEBIT">Admin debit</option>
                    <option value="BONUS">Bonus</option>
                    <option value="REFUND">Exceptional refund</option>
                  </select>
                </div>
                <div><Label>Amount (tokens)</Label><input required type="number" min={1} value={adjustForm.amount} onChange={(e) => setAdjustForm({ ...adjustForm, amount: e.target.value })} /></div>
              </div>
              <div><Label>Reason (required, min 5 characters)</Label><textarea required minLength={5} rows={2} value={adjustForm.reason} onChange={(e) => setAdjustForm({ ...adjustForm, reason: e.target.value })} /></div>
              {adjustForm.type === 'REFUND' && (
                <label className="checkbox-row">
                  <input type="checkbox" checked={adjustForm.approved} onChange={(e) => setAdjustForm({ ...adjustForm, approved: e.target.checked })} />
                  I confirm exceptional approval for this refund
                </label>
              )}
              <Button type="submit" variant="danger">Record adjustment</Button>
            </form>
          </Card>
        </div>
      )}

      {tab === 'transactions' && (
        <Card>
          <div className="card-head">
            <h3>Immutable token ledger ({transactions?.total ?? 0})</h3>
            <div className="filter-row">
              <select value={txType} onChange={(e) => setTxType(e.target.value as '' | TransactionType)}>
                <option value="">All types</option>
                {TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
              </select>
              <input placeholder="Search description / customer…" value={txSearch} onChange={(e) => setTxSearch(e.target.value)} />
              <Button variant="secondary" onClick={exportCsv}><Download size={15} /> CSV</Button>
            </div>
          </div>
          <div className="table-wrap"><table>
            <thead><tr><th>Date</th><th>Customer</th><th>Type</th><th>Tokens</th><th>Balance after</th><th>Reserved after</th><th>By</th><th>Notes</th></tr></thead>
            <tbody>{(transactions?.data ?? []).map((t) => (
              <tr key={t.id}>
                <td className="nowrap">{formatDate(t.created_at)}</td>
                <td>{t.wallet?.user?.email ?? `#${t.wallet_id}`}</td>
                <td><Badge value={t.type} /></td>
                <td className={t.amount > 0 ? 'positive' : 'negative'}>{t.amount > 0 ? '+' : ''}{t.amount}</td>
                <td>{t.balance_after}</td>
                <td>{t.reserved_after ?? '—'}</td>
                <td>{t.performer?.name ?? 'System'}</td>
                <td className="muted small">{t.description ?? t.idempotency_key}</td>
              </tr>
            ))}</tbody>
          </table></div>
          {transactions?.data.length === 0 && <EmptyState title="No transactions match the filter" />}
        </Card>
      )}

      {tab === 'audit' && (
        <Card>
          <div className="card-head"><h3><ShieldCheck size={18} /> Audit log</h3></div>
          <div className="table-wrap"><table>
            <thead><tr><th>Date</th><th>Actor</th><th>Action</th><th>Subject</th><th>Reason</th></tr></thead>
            <tbody>{(auditLogs?.data ?? []).map((log) => (
              <tr key={log.id}>
                <td className="nowrap">{formatDate(log.created_at)}</td>
                <td>{log.actor?.name ?? 'System'}</td>
                <td><code>{log.action}</code></td>
                <td>{log.subject_type ? `${log.subject_type} #${log.subject_id}` : '—'}</td>
                <td>{log.reason ?? '—'}</td>
              </tr>
            ))}</tbody>
          </table></div>
          {auditLogs?.data.length === 0 && <EmptyState title="No audit events" />}
        </Card>
      )}
    </div>
  );
}
