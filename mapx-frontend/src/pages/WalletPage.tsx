import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Download, Filter, History, Receipt, ShoppingCart } from 'lucide-react';
import { download, get, idempotencyKey, post, safeRedirectUrl } from '../api';
import { useAuth } from '../context/AuthContext';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Badge, Button, Card, EmptyState, formatDate } from '../components/ui';
import type { Paginated, TokenPackage, TokenPurchase, TransactionType, WalletTransaction } from '../types';

const TRANSACTION_TYPES: Array<{ value: '' | TransactionType; label: string }> = [
  { value: '', label: 'All transactions' },
  { value: 'PURCHASE', label: 'Purchases' },
  { value: 'RESERVATION', label: 'Reservations' },
  { value: 'DEBIT', label: 'Service charges' },
  { value: 'RELEASE', label: 'Released' },
  { value: 'BONUS', label: 'Bonuses' },
  { value: 'ADMIN_CREDIT', label: 'Admin credits' },
  { value: 'REFUND', label: 'Refunds' },
];

export function WalletPage() {
  const { refreshWallet, wallet } = useAuth();
  const [params] = useSearchParams();
  const [packages, setPackages] = useState<TokenPackage[]>([]);
  const [transactions, setTransactions] = useState<Paginated<WalletTransaction> | null>(null);
  const [purchases, setPurchases] = useState<Paginated<TokenPurchase> | null>(null);
  const [typeFilter, setTypeFilter] = useState<'' | TransactionType>('');
  const [busyPackage, setBusyPackage] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(
    params.get('purchase_completed') ? 'Payment confirmed. Tokens have been credited to your wallet.' : null,
  );
  const [tab, setTab] = useState<'transactions' | 'purchases'>('transactions');

  const load = useCallback(async () => {
    const [pkgs, tx, pur] = await Promise.all([
      get<{ data: TokenPackage[] }>('/token-packages'),
      get<Paginated<WalletTransaction>>(`/wallet/transactions${typeFilter ? `?type=${typeFilter}` : ''}`),
      get<Paginated<TokenPurchase>>('/token-purchases'),
    ]);
    setPackages(pkgs.data);
    setTransactions(tx);
    setPurchases(pur);
  }, [typeFilter]);

  useEffect(() => {
    void load().catch((e) => setError(e instanceof Error ? e.message : 'Unable to load wallet'));
  }, [load]);

  useEffect(() => {
    if (params.get('purchase_completed')) void refreshWallet();
  }, [params, refreshWallet]);

  const buy = async (pkg: TokenPackage) => {
    setBusyPackage(pkg.id);
    setError(null);
    try {
      const result = await post<{ checkout_url: string }>('/token-purchases', {
        token_package_id: pkg.id,
        idempotency_key: idempotencyKey('purchase'),
      });
      const safeUrl = result.checkout_url ? safeRedirectUrl(result.checkout_url) : null;
      if (safeUrl) {
        window.location.assign(safeUrl);
      } else {
        await refreshWallet();
        await load();
        setNotice('Purchase initiated.');
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to start purchase');
    } finally {
      setBusyPackage(null);
    }
  };

  const invoice = async (purchaseId: number, invoiceNumber?: string) => {
    try {
      await download(`/token-purchases/${purchaseId}/invoice`, `${invoiceNumber ?? 'invoice'}.pdf`);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Invoice unavailable');
    }
  };

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">MAP X TOKENS</span>
          <h1>My Token Wallet</h1>
          <p className="muted">Internal credits for ECU calibration services. No transfers, no cash-out, no cryptocurrency.</p>
        </div>
      </div>

      <Alert kind="success" message={notice} />
      <Alert message={error} />

      <div className="wallet-overview">
        <Card className="wallet-hero">
          <div className="stat-label"><TokenIcon size={22} /> Available balance</div>
          <div className="wallet-hero-number">{wallet?.balance.toLocaleString() ?? 0} <span className="unit">tokens</span></div>
          <p className="wallet-hero-sub">Use these tokens to reserve and pay for tuning services.</p>
          <div className="wallet-meta-row">
            <div><span>Reserved</span><strong>{wallet?.reserved_balance.toLocaleString() ?? 0}</strong></div>
            <div><span>Total purchased</span><strong>{wallet?.total_purchased.toLocaleString() ?? 0}</strong></div>
            <div><span>Total spent</span><strong>{wallet?.total_spent.toLocaleString() ?? 0}</strong></div>
          </div>
        </Card>
        <Card className="wallet-note">
          <h3>How MAP X Tokens work</h3>
          <ol>
            <li>Buy a token package through the verified payment gateway.</li>
            <li>Tokens appear in your wallet after server-side payment confirmation.</li>
            <li>Placing an order reserves the exact token cost — nothing is debited yet.</li>
            <li>On completion, reserved tokens are permanently debited. Cancellation or rejection releases them.</li>
          </ol>
          <p className="muted small">
            Tokens are platform-internal credits only. {wallet?.expiration_enabled
              ? 'Token expiration is currently enabled.' : 'Tokens do not expire.'}
          </p>
        </Card>
      </div>

      <section>
        <div className="section-head">
          <h2><ShoppingCart size={20} /> Buy MAP X Tokens</h2>
          <span className="muted small">Prices in TND · Bonus tokens included</span>
        </div>
        <div className="package-grid">
          {packages.map((pkg) => (
            <Card key={pkg.id} className={`package-card ${pkg.bonus_tokens > 0 ? 'featured' : ''}`}>
              {pkg.bonus_tokens > 0 && <span className="ribbon">+{pkg.bonus_tokens} BONUS</span>}
              <div className="package-icon"><TokenIcon size={36} /></div>
              <h3>{pkg.name}</h3>
              <p className="muted small">{pkg.description ?? 'MAP X token package'}</p>
              <div className="package-tokens">{pkg.total_tokens.toLocaleString()} <span>tokens</span></div>
              <div className="package-price">{pkg.price} <span>{pkg.currency}</span></div>
              <Button
                full
                disabled={busyPackage === pkg.id}
                onClick={() => void buy(pkg)}
              >
                {busyPackage === pkg.id ? 'Redirecting…' : 'Purchase package'}
              </Button>
            </Card>
          ))}
          {packages.length === 0 && <EmptyState title="No packages available" />}
        </div>
      </section>

      <Card>
        <div className="card-head">
          <div className="tabs">
            <button type="button" className={tab === 'transactions' ? 'active' : ''} onClick={() => setTab('transactions')}>
              <History size={16} /> Transaction history
            </button>
            <button type="button" className={tab === 'purchases' ? 'active' : ''} onClick={() => setTab('purchases')}>
              <Receipt size={16} /> Purchases &amp; invoices
            </button>
          </div>
          {tab === 'transactions' && (
            <div className="filter-row">
              <Filter size={15} />
              <select value={typeFilter} onChange={(e) => setTypeFilter(e.target.value as '' | TransactionType)}>
                {TRANSACTION_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
              </select>
            </div>
          )}
        </div>

        {tab === 'transactions' ? (
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Date</th><th>Type</th><th>Description</th><th>Tokens</th><th>Balance after</th><th>Reserved after</th></tr>
              </thead>
              <tbody>
                {(transactions?.data ?? []).map((t) => (
                  <tr key={t.id}>
                    <td className="nowrap">{formatDate(t.created_at)}</td>
                    <td><Badge value={t.type} /></td>
                    <td>{t.description ?? (t.reference_type ? `${t.reference_type} #${t.reference_id}` : '—')}</td>
                    <td className={`nowrap ${t.amount > 0 ? 'positive' : 'negative'}`}>
                      <TokenIcon size={15} /> {t.amount > 0 ? '+' : ''}{t.amount}
                    </td>
                    <td>{t.balance_after}</td>
                    <td>{t.reserved_after ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {transactions?.data.length === 0 && <EmptyState title="No transactions found" />}
          </div>
        ) : (
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Date</th><th>Reference</th><th>Package</th><th>Amount</th><th>Tokens</th><th>Status</th><th>Invoice</th></tr>
              </thead>
              <tbody>
                {(purchases?.data ?? []).map((p) => (
                  <tr key={p.id}>
                    <td className="nowrap">{formatDate(p.created_at)}</td>
                    <td><code>{p.payment_reference}</code></td>
                    <td>{p.package?.name ?? '—'}</td>
                    <td>{p.price} {p.currency}</td>
                    <td><TokenIcon size={15} /> {p.total_tokens}</td>
                    <td><Badge value={p.status} /></td>
                    <td>
                      {p.invoice ? (
                        <button className="link-btn" onClick={() => void invoice(p.id, p.invoice?.invoice_number)}>
                          <Download size={15} /> {p.invoice.invoice_number}
                        </button>
                      ) : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {purchases?.data.length === 0 && <EmptyState title="No purchases yet" />}
          </div>
        )}
      </Card>
    </div>
  );
}
