import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Menu, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const NAV_ITEMS = [
  { label: 'Home', href: '#home' },
  { label: 'Services', href: '#services' },
  { label: 'How It Works', href: '#how-it-works' },
  { label: 'Token Pricing', href: '#pricing' },
  { label: 'FAQ', href: '#faq' },
  { label: 'Contact', href: '#contact' },
];

export function PublicNavbar() {
  const { user } = useAuth();
  const [scrolled, setScrolled] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 40);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  return (
    <header className={`pub-nav ${scrolled || menuOpen ? 'is-scrolled' : ''}`}>
      <div className="pub-nav-inner">
        <a href="#home" className="pub-brand" onClick={() => setMenuOpen(false)}>
          <span className="pub-brand-mark">MAP<span>X</span></span>
          <span className="pub-brand-sub">ECU TUNING</span>
        </a>

        <nav className="pub-nav-links" aria-label="Primary navigation">
          {NAV_ITEMS.map((item) => (
            <a key={item.href} href={item.href} className="pub-nav-link">
              {item.label}
            </a>
          ))}
        </nav>

        <div className="pub-nav-actions">
          {user ? (
            <Link to="/dashboard" className="btn btn-primary btn-sm">
              Dashboard
            </Link>
          ) : (
            <>
              <Link to="/login" className="pub-nav-login">Login</Link>
              <Link to="/login?mode=register" className="btn btn-primary btn-sm">
                Register
              </Link>
            </>
          )}
          <button
            type="button"
            className="pub-menu-btn"
            aria-label={menuOpen ? 'Close menu' : 'Open menu'}
            onClick={() => setMenuOpen((v) => !v)}
          >
            {menuOpen ? <X size={22} /> : <Menu size={22} />}
          </button>
        </div>
      </div>

      {menuOpen && (
        <div className="pub-mobile-menu">
          {NAV_ITEMS.map((item) => (
            <a
              key={item.href}
              href={item.href}
              className="pub-mobile-link"
              onClick={() => setMenuOpen(false)}
            >
              {item.label}
            </a>
          ))}
          <div className="pub-mobile-actions">
            {user ? (
              <Link to="/dashboard" className="btn btn-primary full" onClick={() => setMenuOpen(false)}>
                Dashboard
              </Link>
            ) : (
              <>
                <Link to="/login" className="btn btn-secondary full" onClick={() => setMenuOpen(false)}>
                  Login
                </Link>
                <Link to="/login?mode=register" className="btn btn-primary full" onClick={() => setMenuOpen(false)}>
                  Register
                </Link>
              </>
            )}
          </div>
        </div>
      )}
    </header>
  );
}
