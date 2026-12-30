import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { ClipboardList, Coins, Home, KeyRound, LayoutDashboard, LogOut, ShieldCheck, ShoppingBag, Wrench } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { NotificationBell } from './NotificationBell';
import { TokenIcon } from './TokenIcon';
import { Button } from './ui';

export function Layout() {
  const { user, wallet, logout } = useAuth();
  const navigate = useNavigate();

  if (!user) return null;

  const links = [
    { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard, show: true },
    { to: '/wallet', label: 'My Wallet', icon: Coins, show: user.role === 'customer' },
    { to: '/order/new', label: 'New Order', icon: ShoppingBag, show: user.role === 'customer' },
    { to: '/orders', label: user.role === 'customer' ? 'My Orders' : 'Orders', icon: ClipboardList, show: true },
    { to: '/technician', label: 'Technician', icon: Wrench, show: user.role === 'technician' },
    { to: '/admin', label: 'Admin', icon: ShieldCheck, show: user.role === 'admin' },
  ];

  return (
    <div className="app-shell">
      <header className="topbar">
        <div className="topbar-inner">
          <NavLink to="/" className="brand" title="Back to public homepage">
            <span className="brand-mark">MAP<span>X</span></span>
            <span className="brand-sub">ECU TUNING</span>
          </NavLink>

          <nav className="nav-links">
            <NavLink to="/" className="nav-link" end>
              <Home size={16} /> Home
            </NavLink>
            {links.filter((l) => l.show).map(({ to, label, icon: Icon }) => (
              <NavLink key={to} to={to} className={({ isActive }) => `nav-link ${isActive ? 'active' : ''}`}>
                <Icon size={17} /> {label}
              </NavLink>
            ))}
          </nav>

          <div className="topbar-right">
            {user.role === 'customer' && wallet && (
              <NavLink to="/wallet" className="nav-balance" title="Available MAP X tokens">
                <TokenIcon size={22} />
                <span className="nav-balance-value">{wallet.balance.toLocaleString()}</span>
                <span className="nav-balance-label">tokens</span>
              </NavLink>
            )}
            <NotificationBell />
            <NavLink to="/security" className="btn btn-ghost icon-btn" title="Account security &amp; password">
              <KeyRound size={17} />
            </NavLink>
            <div className="user-chip">
              <span className="user-name">{user.name}</span>
              <span className={`role-pill role-${user.role}`}>{user.role}</span>
            </div>
            <Button
              variant="ghost"
              className="icon-btn"
              title="Sign out"
              onClick={async () => { await logout(); navigate('/'); }}
            >
              <LogOut size={18} />
            </Button>
          </div>
        </div>
      </header>

      <main className="page-container">
        <Outlet />
      </main>

      <footer className="footer">
        <span>MAP X — Professional ECU Calibration</span>
        <span>Internal token credits · Private MinIO storage · TND</span>
      </footer>
    </div>
  );
}
