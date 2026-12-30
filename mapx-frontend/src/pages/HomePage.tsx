import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  Cpu,
  Download,
  FileCheck2,
  Gauge,
  Lock,
  Mail,
  MapPin,
  Phone,
  ShieldCheck,
  Sparkles,
  Star,
  UploadCloud,
  Wallet,
  Wrench,
} from 'lucide-react';
import { get, post } from '../api';
import { HeroVideo } from '../components/HeroVideo';
import { PublicNavbar } from '../components/PublicNavbar';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Button } from '../components/ui';
import { useAuth } from '../context/AuthContext';
import type { Service, TokenPackage } from '../types';

const BRANDS = [
  'BMW', 'Audi', 'Mercedes-Benz', 'Volkswagen', 'Porsche', 'Peugeot',
  'Renault', 'Ford', 'SEAT', 'Škoda', 'Alfa Romeo', 'Toyota',
];

const STEPS = [
  {
    num: '01',
    icon: Wallet,
    title: 'Purchase MAP X Tokens',
    desc: 'Top up your secure wallet with transparent TND token packages. Bonus tokens are added automatically after verified payment.',
  },
  {
    num: '02',
    icon: UploadCloud,
    title: 'Upload Original ECU File',
    desc: 'Select your vehicle, ECU type, and requested service, then drag-and-drop your original file into private encrypted storage.',
  },
  {
    num: '03',
    icon: Cpu,
    title: 'Expert Calibration',
    desc: 'Our calibration specialists process your file externally using professional engineering software. Tokens stay reserved — never double charged.',
  },
  {
    num: '04',
    icon: Download,
    title: 'Download Tuned File',
    desc: 'Receive an instant email and in-app notification when ready. Download your processed file safely and read technician notes.',
  },
];

const TESTIMONIALS = [
  {
    name: 'Karim Ben Salem',
    role: 'Founder, Tunis Performance Garage',
    quote: 'MAP X completely streamlined how our workshop exchanges ECU files. Token reservations protect our budget and turnaround times are remarkably consistent.',
  },
  {
    name: 'Mehdi Gharbi',
    role: 'Lead Diagnostician, AutoTech Sfax',
    quote: 'Knowing every original dump is preserved privately with checksum logs and direct messaging inside each order gives our team total peace of mind.',
  },
  {
    name: 'Yassine Trabelsi',
    role: 'Master Tuner, Apex Motorsport',
    quote: 'Clean pricing, zero surprises, and fast delivery on EDC17 and MED17 calibrations. Best commercial ECU platform we have used in North Africa.',
  },
];

const FAQS = [
  {
    q: 'How does the MAP X token system work?',
    a: 'You purchase internal MAP X Token packages upfront. When placing an ECU order, the exact token cost is reserved in your wallet — never permanently debited until your processed file is delivered and the order is completed. If an order is cancelled or rejected, reserved tokens are automatically released.',
  },
  {
    q: 'Are my original and processed ECU files stored securely?',
    a: 'Yes. Both original and processed files are stored in private MinIO object storage with strict ownership and role-based authorization. Every upload and download is recorded in an immutable audit log, and downloads use authenticated streaming or temporary signed URLs.',
  },
  {
    q: 'Will my original ECU file ever be overwritten?',
    a: 'Never. MAP X assigns a unique immutable storage key to every uploaded file. Your original ECU dump is preserved permanently even after the calibrated result file is delivered.',
  },
  {
    q: 'What file formats and sizes are supported?',
    a: 'MAP X supports standard automotive binary and archive formats including .bin, .ori, .mod, .ecu, .hex, .s19, .ols, .kp, .map, .fls, .mpc, .epr, .zip, .rar, and .7z. File size limits and extensions are configurable by administrators (50 MB default).',
  },
  {
    q: 'How are files modified?',
    a: 'Every calibration file is carefully engineered by experienced MAP X specialists using licensed professional tuning software. We do not perform automated black-box ECU modifications.',
  },
  {
    q: 'Do I receive a notification when my file is ready?',
    a: 'Yes. As soon as our team confirms delivery of your processed file, you receive both an email notification and an in-app alert with a direct link to download your file and review any completion notes.',
  },
];

const SERVICE_ICONS = [Gauge, Wrench, Sparkles, Cpu];

export function HomePage() {
  const { user } = useAuth();
  const [services, setServices] = useState<Service[]>([]);
  const [packages, setPackages] = useState<TokenPackage[]>([]);
  const [catalogLoaded, setCatalogLoaded] = useState(false);
  const [openFaq, setOpenFaq] = useState<number | null>(0);

  const [contact, setContact] = useState({ name: '', email: '', phone: '', subject: '', message: '' });
  const [contactBusy, setContactBusy] = useState(false);
  const [contactError, setContactError] = useState<string | null>(null);
  const [contactSuccess, setContactSuccess] = useState<string | null>(null);

  useEffect(() => {
    Promise.all([
      get<{ data: Service[] }>('/public/services').catch(() => ({ data: [] as Service[] })),
      get<{ data: TokenPackage[] }>('/public/token-packages').catch(() => ({ data: [] as TokenPackage[] })),
    ]).then(([svc, pkg]) => {
      setServices(svc.data);
      setPackages(pkg.data);
      setCatalogLoaded(true);
    });
  }, []);

  const submitContact = async (e: FormEvent) => {
    e.preventDefault();
    setContactBusy(true);
    setContactError(null);
    setContactSuccess(null);
    try {
      const res = await post<{ message: string }>('/public/contact', contact);
      setContactSuccess(res.message);
      setContact({ name: '', email: '', phone: '', subject: '', message: '' });
    } catch (err) {
      setContactError(err instanceof Error ? err.message : 'Unable to send your message right now.');
    } finally {
      setContactBusy(false);
    }
  };

  return (
    <div className="pub-page">
      <PublicNavbar />
      <HeroVideo />

      {/* Supported Brands */}
      <section id="brands" className="pub-brands-section">
        <div className="pub-container">
          <p className="pub-brands-label">TRUSTED CALIBRATIONS ACROSS LEADING AUTOMOTIVE BRANDS</p>
          <div className="pub-brands-grid">
            {BRANDS.map((brand) => (
              <div key={brand} className="pub-brand-item">{brand}</div>
            ))}
          </div>
        </div>
      </section>

      {/* Services */}
      <section id="services" className="pub-section pub-section-light">
        <div className="pub-container">
          <div className="pub-section-head">
            <span className="eyebrow">ECU FILE SERVICES</span>
            <h2>Precision Calibration Tailored to Every Engine</h2>
            <p className="muted">
              Transparent token pricing calculated strictly by the backend. Submit your original file and track every stage in real time.
            </p>
          </div>

          {!catalogLoaded ? (
            <div className="pub-grid-4">
              {[0, 1, 2, 3].map((i) => <div key={i} className="pub-service-card skeleton" />)}
            </div>
          ) : services.length === 0 ? (
            <div className="card" style={{ textAlign: 'center', padding: 32 }}>
              <p className="muted">Service catalog will appear once the API is connected.</p>
            </div>
          ) : (
            <div className="pub-grid-4">
              {services.map((service, idx) => {
                const Icon = SERVICE_ICONS[idx % SERVICE_ICONS.length];
                return (
                  <div key={service.id} className="pub-service-card">
                    <div className="pub-service-top">
                      <div className="pub-icon-box"><Icon size={22} /></div>
                      <span className="pub-category-pill">{service.category ?? 'ECU Tuning'}</span>
                    </div>
                    <h3>{service.name}</h3>
                    <p className="muted">{service.description ?? 'Custom engineered ECU calibration file service.'}</p>
                    <div className="pub-service-footer">
                      <span className="pub-token-tag">
                        <TokenIcon size={17} /> {service.token_price} tokens
                      </span>
                      <Link
                        to={user?.role === 'customer' ? '/order/new' : '/login?mode=register'}
                        className="link"
                      >
                        Order now <ArrowRight size={15} />
                      </Link>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </section>

      {/* How It Works */}
      <section id="how-it-works" className="pub-section pub-section-white">
        <div className="pub-container">
          <div className="pub-section-head">
            <span className="eyebrow">HOW MAP X WORKS</span>
            <h2>From Original Read to Delivered File in Four Steps</h2>
            <p className="muted">
              A seamless workflow engineered for automotive workshops, independent tuners, and fleet operators.
            </p>
          </div>

          <div className="pub-steps-grid">
            {STEPS.map((step) => {
              const Icon = step.icon;
              return (
                <div key={step.num} className="pub-step-card">
                  <span className="pub-step-num">{step.num}</span>
                  <div className="pub-icon-box dark"><Icon size={22} /></div>
                  <h3>{step.title}</h3>
                  <p className="muted">{step.desc}</p>
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* Security & Quality Strip */}
      <section className="pub-trust-banner">
        <div className="pub-container pub-trust-grid">
          <div className="pub-trust-item">
            <Lock size={24} />
            <div>
              <strong>Private Object Storage</strong>
              <span>Files isolated per order with temporary signed URLs.</span>
            </div>
          </div>
          <div className="pub-trust-item">
            <FileCheck2 size={24} />
            <div>
              <strong>SHA-256 Integrity Verified</strong>
              <span>Every original &amp; processed file is checksummed and logged.</span>
            </div>
          </div>
          <div className="pub-trust-item">
            <ShieldCheck size={24} />
            <div>
              <strong>Protected Token Escrow</strong>
              <span>Permanent deduction only after delivery confirmation.</span>
            </div>
          </div>
        </div>
      </section>

      {/* Token Packages & Pricing */}
      <section id="pricing" className="pub-section pub-section-light">
        <div className="pub-container">
          <div className="pub-section-head">
            <span className="eyebrow">TOKEN PRICING</span>
            <h2>Simple Packages Built to Scale With Your Workshop</h2>
            <p className="muted">
              Internal platform credits with no hidden subscriptions. Bigger packages unlock generous bonus tokens.
            </p>
          </div>

          {!catalogLoaded ? (
            <div className="pub-grid-4">
              {[0, 1, 2, 3].map((i) => <div key={i} className="pub-pricing-card skeleton" />)}
            </div>
          ) : packages.length === 0 ? (
            <div className="card" style={{ textAlign: 'center', padding: 32 }}>
              <p className="muted">Token packages will appear once the API is connected.</p>
            </div>
          ) : (
            <div className="pub-grid-4">
              {packages.map((pkg) => {
                const isFeatured = pkg.bonus_tokens > 0 && pkg.name.toLowerCase() === 'pro';
                return (
                  <div
                    key={pkg.id}
                    className={`pub-pricing-card ${isFeatured ? 'featured' : ''}`}
                  >
                    {pkg.bonus_tokens > 0 && (
                      <span className="pub-bonus-badge">
                        {isFeatured ? 'MOST POPULAR · ' : ''}+{pkg.bonus_tokens} BONUS
                      </span>
                    )}
                    <div className="package-icon"><TokenIcon size={36} /></div>
                    <h3>{pkg.name}</h3>
                    <p className="muted small">{pkg.description ?? 'Flexible MAP X token bundle.'}</p>
                    <div className="pub-price-row">
                      <strong>{pkg.price}</strong>
                      <span>{pkg.currency}</span>
                    </div>
                    <div className="pub-token-total">
                      {pkg.total_tokens.toLocaleString()} total tokens
                    </div>
                    <ul className="pub-pkg-features">
                      <li><CheckCircle2 size={15} /> {pkg.token_amount} base tokens</li>
                      {pkg.bonus_tokens > 0 && (
                        <li><CheckCircle2 size={15} /> {pkg.bonus_tokens} free bonus tokens</li>
                      )}
                      <li><CheckCircle2 size={15} /> Instant PDF invoice</li>
                      <li><CheckCircle2 size={15} /> Full order tracking &amp; messaging</li>
                    </ul>
                    <Link
                      to={user?.role === 'customer' ? '/wallet' : '/login?mode=register'}
                      className={`btn full ${isFeatured ? 'btn-primary' : 'btn-secondary'}`}
                    >
                      {user?.role === 'customer' ? 'Buy Package' : 'Get Started'} <ArrowRight size={15} />
                    </Link>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </section>

      {/* Testimonials */}
      <section className="pub-section pub-section-white">
        <div className="pub-container">
          <div className="pub-section-head">
            <span className="eyebrow">WORKSHOP FEEDBACK</span>
            <h2>Built With Performance Professionals</h2>
          </div>

          <div className="pub-testimonials-grid">
            {TESTIMONIALS.map((item) => (
              <div key={item.name} className="pub-testimonial-card">
                <div className="pub-stars" aria-label="5 out of 5 stars">
                  {[0, 1, 2, 3, 4].map((n) => <Star key={n} size={16} fill="#E30613" color="#E30613" />)}
                </div>
                <p className="pub-quote">&ldquo;{item.quote}&rdquo;</p>
                <div className="pub-author">
                  <div className="pub-avatar">{item.name.split(' ').map((w) => w[0]).slice(0, 2).join('')}</div>
                  <div>
                    <strong>{item.name}</strong>
                    <span className="muted small">{item.role}</span>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* FAQ */}
      <section id="faq" className="pub-section pub-section-light">
        <div className="pub-container pub-faq-wrap">
          <div className="pub-section-head">
            <span className="eyebrow">FREQUENTLY ASKED QUESTIONS</span>
            <h2>Everything You Need to Know</h2>
          </div>

          <div className="pub-faq-list">
            {FAQS.map((item, idx) => {
              const isOpen = openFaq === idx;
              return (
                <div key={item.q} className={`pub-faq-item ${isOpen ? 'open' : ''}`}>
                  <button
                    type="button"
                    className="pub-faq-q"
                    onClick={() => setOpenFaq(isOpen ? null : idx)}
                    aria-expanded={isOpen}
                  >
                    <span>{item.q}</span>
                    <ChevronDown size={18} className="pub-faq-chevron" />
                  </button>
                  {isOpen && <div className="pub-faq-a">{item.a}</div>}
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* Contact */}
      <section id="contact" className="pub-section pub-section-white">
        <div className="pub-container pub-contact-grid">
          <div className="pub-contact-info">
            <span className="eyebrow">GET IN TOUCH</span>
            <h2>Ready to Partner With MAP X?</h2>
            <p className="muted">
              Have a custom ECU request, workshop volume inquiry, or technical question? Our calibration specialists are here to help.
            </p>

            <div className="pub-contact-items">
              <div>
                <div className="pub-icon-box"><Mail size={19} /></div>
                <div>
                  <strong>Email</strong>
                  <span className="muted">support@mapx.tn</span>
                </div>
              </div>
              <div>
                <div className="pub-icon-box"><Phone size={19} /></div>
                <div>
                  <strong>Support Desk</strong>
                  <span className="muted">+216 71 000 000</span>
                </div>
              </div>
              <div>
                <div className="pub-icon-box"><MapPin size={19} /></div>
                <div>
                  <strong>Location</strong>
                  <span className="muted">Tunis, Tunisia · Serving Workshops Globally</span>
                </div>
              </div>
            </div>
          </div>

          <div className="card pub-contact-card">
            <h3>Send Us a Message</h3>
            <p className="muted small" style={{ marginBottom: 16 }}>We typically respond within one business day.</p>
            <Alert kind="error" message={contactError} />
            <Alert kind="success" message={contactSuccess} />
            <form onSubmit={submitContact} className="stack" style={{ marginTop: contactError || contactSuccess ? 12 : 0 }}>
              <div className="form-grid-2">
                <div>
                  <label className="field-label">Full name</label>
                  <input required value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} placeholder="Your name" />
                </div>
                <div>
                  <label className="field-label">Email</label>
                  <input required type="email" value={contact.email} onChange={(e) => setContact({ ...contact, email: e.target.value })} placeholder="you@workshop.com" />
                </div>
              </div>
              <div className="form-grid-2">
                <div>
                  <label className="field-label">Phone (optional)</label>
                  <input value={contact.phone} onChange={(e) => setContact({ ...contact, phone: e.target.value })} placeholder="+216 ..." />
                </div>
                <div>
                  <label className="field-label">Subject</label>
                  <input required value={contact.subject} onChange={(e) => setContact({ ...contact, subject: e.target.value })} placeholder="ECU file inquiry" />
                </div>
              </div>
              <div>
                <label className="field-label">Message</label>
                <textarea required minLength={10} rows={4} value={contact.message} onChange={(e) => setContact({ ...contact, message: e.target.value })} placeholder="Tell us about your vehicle, ECU type, or workshop needs…" />
              </div>
              <Button type="submit" full disabled={contactBusy}>
                {contactBusy ? 'Sending…' : 'Send Message'} <ArrowRight size={16} />
              </Button>
            </form>
          </div>
        </div>
      </section>

      {/* Footer */}
      <footer className="pub-footer">
        <div className="pub-container pub-footer-grid">
          <div className="pub-footer-brand">
            <div className="pub-brand-mark white">MAP<span>X</span></div>
            <p>
              Professional ECU file services, encrypted file exchange, and a transparent token-based platform built for modern automotive workshops.
            </p>
          </div>
          <div>
            <h4>Platform</h4>
            <a href="#home">Home</a>
            <a href="#services">Services</a>
            <a href="#how-it-works">How It Works</a>
            <a href="#pricing">Token Pricing</a>
          </div>
          <div>
            <h4>Support</h4>
            <a href="#faq">FAQ</a>
            <a href="#contact">Contact</a>
            <Link to="/login">Customer Login</Link>
            <Link to="/login?mode=register">Create Account</Link>
          </div>
          <div>
            <h4>Security &amp; Credits</h4>
            <span className="pub-footer-note">Private MinIO S3 storage with SHA-256 verification and full audit trails.</span>
            <span className="pub-footer-note">Internal MAP X Tokens only · No cryptocurrency · Currency: TND.</span>
          </div>
        </div>
        <div className="pub-container pub-footer-bottom">
          <span>© {new Date().getFullYear()} MAP X. All rights reserved.</span>
          <span>Precision Automotive Calibration Platform</span>
        </div>
      </footer>
    </div>
  );
}
