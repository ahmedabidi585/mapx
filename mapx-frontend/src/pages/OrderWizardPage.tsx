import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { AlertCircle, ArrowRight, CheckCircle2, Coins, FileText, Lock, ShieldCheck } from 'lucide-react';
import { get, idempotencyKey, post, uploadWithProgress } from '../api';
import { useAuth } from '../context/AuthContext';
import { FileDropzone } from '../components/FileDropzone';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Button, Card, Label } from '../components/ui';
import type { FileConfig, Order, Quote, Service } from '../types';

export function OrderWizardPage() {
  const { wallet, refreshWallet } = useAuth();
  const navigate = useNavigate();
  const [services, setServices] = useState<Service[]>([]);
  const [fileConfig, setFileConfig] = useState<FileConfig | null>(null);
  const [serviceId, setServiceId] = useState<string>('');
  const [vehicleInfo, setVehicleInfo] = useState('');
  const [ecuType, setEcuType] = useState('');
  const [notes, setNotes] = useState('');
  const [originalFile, setOriginalFile] = useState<File | null>(null);
  const [fileError, setFileError] = useState<string | null>(null);
  const [uploadProgress, setUploadProgress] = useState<number | null>(null);
  const [quote, setQuote] = useState<Quote | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [formKey] = useState(() => idempotencyKey('order'));

  useEffect(() => {
    void get<{ data: Service[] }>('/services')
      .then((r) => {
        setServices(r.data);
        if (r.data.length > 0 && !serviceId) setServiceId(String(r.data[0].id));
      })
      .catch((e) => setError(e instanceof Error ? e.message : 'Unable to load services'));

    void get<{ data: FileConfig }>('/public/file-config')
      .then((r) => setFileConfig(r.data))
      .catch(() => {});
  }, [serviceId]);

  useEffect(() => {
    if (!serviceId) return;
    setQuote(null);
    void post<{ data: Quote }>('/orders/quote', { service_id: Number(serviceId) })
      .then((r) => setQuote(r.data))
      .catch((e) => setError(e instanceof Error ? e.message : 'Unable to calculate quote'));
  }, [serviceId, wallet?.balance]);

  const selected = services.find((s) => String(s.id) === serviceId);
  const cost = quote?.token_cost ?? selected?.token_price ?? 0;
  const available = wallet?.balance ?? 0;
  const estimatedRemaining = Math.max(available - cost, 0);
  const sufficient = quote ? quote.sufficient : available >= cost && cost > 0;

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (submitting || !sufficient) return;

    if (!vehicleInfo.trim()) {
      setError('Please enter your vehicle information (make, model, engine).');
      return;
    }
    if (!ecuType.trim()) {
      setError('Please enter the ECU type (e.g. Bosch EDC17C46, Siemens SID807).');
      return;
    }
    if (!originalFile) {
      setFileError('Please upload your original ECU file before submitting the order.');
      return;
    }

    setSubmitting(true);
    setError(null);
    setFileError(null);
    setUploadProgress(0);

    try {
      const formData = new FormData();
      formData.append('service_id', serviceId);
      formData.append('vehicle_info', vehicleInfo.trim());
      formData.append('ecu_type', ecuType.trim());
      if (notes.trim()) formData.append('notes', notes.trim());
      formData.append('idempotency_key', formKey);
      formData.append('original_file', originalFile);

      const result = await uploadWithProgress<{ data: Order }>(
        '/orders',
        formData,
        (pct) => setUploadProgress(pct),
      );

      await refreshWallet();
      navigate(`/orders/${result.data.id}?created=1`);
    } catch (err) {
      setUploadProgress(null);
      setError(err instanceof Error ? err.message : 'Unable to submit order. Please try again.');
      await refreshWallet();
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <span className="eyebrow">TOKEN-POWERED ORDER</span>
          <h1>New Calibration Order</h1>
          <p className="muted">
            Select your service, enter vehicle &amp; ECU details, and securely upload your original file.
          </p>
        </div>
        <Link to="/wallet" className="btn btn-secondary"><Coins size={16} /> My wallet</Link>
      </div>

      <Alert message={error} />

      <div className="wizard-grid">
        <form id="order-form" onSubmit={submit} className="stack">
          <Card>
            <h3>1. Requested service</h3>
            <div className="service-list">
              {services.map((s) => (
                <label key={s.id} className={`service-option ${String(s.id) === serviceId ? 'selected' : ''}`}>
                  <input
                    type="radio"
                    name="service_id"
                    value={s.id}
                    checked={String(s.id) === serviceId}
                    onChange={() => setServiceId(String(s.id))}
                    disabled={submitting}
                  />
                  <div className="service-option-body">
                    <div className="service-option-top">
                      <strong>{s.name}</strong>
                      <span className="token-cost"><TokenIcon size={16} /> {s.token_price} tokens</span>
                    </div>
                    <p className="muted small">{s.description ?? s.category}</p>
                  </div>
                </label>
              ))}
            </div>
          </Card>

          <Card>
            <h3>2. Vehicle &amp; ECU details</h3>
            <div className="stack">
              <div className="form-grid-2">
                <div>
                  <Label>Vehicle *</Label>
                  <input
                    required
                    disabled={submitting}
                    value={vehicleInfo}
                    onChange={(e) => setVehicleInfo(e.target.value)}
                    placeholder="e.g. VW Golf 7 GTD 2.0 TDI 184hp"
                  />
                </div>
                <div>
                  <Label>ECU type *</Label>
                  <input
                    required
                    disabled={submitting}
                    value={ecuType}
                    onChange={(e) => setEcuType(e.target.value)}
                    placeholder="e.g. Bosch EDC17C64"
                  />
                </div>
              </div>
              <div>
                <Label>Customer notes (optional)</Label>
                <textarea
                  disabled={submitting}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  rows={3}
                  placeholder="Hardware modifications, read tool used, special calibration targets…"
                />
              </div>
            </div>
          </Card>

          <Card>
            <div className="card-head" style={{ marginBottom: 12 }}>
              <h3>3. Original ECU file *</h3>
              <span className="security-chip"><Lock size={13} /> Private MinIO Storage</span>
            </div>
            <FileDropzone
              file={originalFile}
              onSelect={setOriginalFile}
              config={fileConfig}
              progress={uploadProgress}
              disabled={submitting}
              label="Drag & drop your original ECU file here"
              error={fileError}
              onError={setFileError}
            />
            <p className="muted small" style={{ marginTop: 10 }}>
              <ShieldCheck size={14} style={{ verticalAlign: 'text-bottom', marginRight: 4 }} />
              Your original file is checksummed (SHA-256), stored privately, and preserved permanently even after delivery.
            </p>
          </Card>
        </form>

        <div className="stack">
          <Card className="quote-card sticky-card">
            <h3><FileText size={18} /> Order summary &amp; token quote</h3>
            <div className="quote-row"><span>Service</span><strong>{selected?.name ?? '—'}</strong></div>
            <div className="quote-row"><span>Vehicle</span><span className="small muted">{vehicleInfo || 'Not entered'}</span></div>
            <div className="quote-row"><span>ECU type</span><span className="small muted">{ecuType || 'Not entered'}</span></div>
            <div className="quote-row">
              <span>Original file</span>
              <span className="small muted" style={{ maxWidth: 160, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                {originalFile ? originalFile.name : 'Not selected'}
              </span>
            </div>
            <div className="quote-row"><span>Service cost</span><strong><TokenIcon size={17} /> {cost}</strong></div>
            <div className="quote-row"><span>Available balance</span><strong><TokenIcon size={17} /> {available}</strong></div>
            <div className="quote-row"><span>Reserved on submit</span><strong>{cost}</strong></div>
            <div className={`quote-row total ${sufficient ? '' : 'short'}`}>
              <span>Estimated remaining</span>
              <strong><TokenIcon size={17} /> {estimatedRemaining}</strong>
            </div>

            {!sufficient && (
              <div className="insufficient-box">
                <AlertCircle size={18} />
                <div>
                  <strong>Insufficient tokens</strong>
                  <p>You need {Math.max(cost - available, 0)} more tokens to place this order.</p>
                  <Link to="/wallet" className="btn btn-primary">Buy Tokens <ArrowRight size={15} /></Link>
                </div>
              </div>
            )}

            {sufficient && (
              <div className="sufficient-box">
                <CheckCircle2 size={18} /> Tokens are reserved now and debited permanently only when your processed file is delivered.
              </div>
            )}

            <Button
              full
              type="submit"
              form="order-form"
              disabled={!sufficient || submitting || !selected}
              style={{ marginTop: 16 }}
            >
              {submitting
                ? (uploadProgress !== null && uploadProgress < 100
                  ? `Uploading file (${uploadProgress}%)…`
                  : 'Submitting order…')
                : `Upload file & reserve ${cost} tokens`}
            </Button>
          </Card>
        </div>
      </div>
    </div>
  );
}
