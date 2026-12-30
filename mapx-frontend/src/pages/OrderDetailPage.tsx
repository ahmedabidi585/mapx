import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import {
  ArrowLeft,
  CheckCircle2,
  Cpu,
  Download,
  ExternalLink,
  FileCheck2,
  FileCode2,
  Lock,
  MessageSquare,
  Send,
  ShieldCheck,
  UserCheck,
  XCircle,
} from 'lucide-react';
import { download, formatBytes, get, patch, post, safeRedirectUrl, uploadWithProgress } from '../api';
import { useAuth } from '../context/AuthContext';
import { FileDropzone } from '../components/FileDropzone';
import { TokenIcon } from '../components/TokenIcon';
import { Alert, Badge, Button, Card, formatDate, Label } from '../components/ui';
import type { FileConfig, Order, OrderMessage, TechnicianOption } from '../types';

export function OrderDetailPage() {
  const { id } = useParams<{ id: string }>();
  const [params] = useSearchParams();
  const { user, refreshWallet } = useAuth();

  const [order, setOrder] = useState<Order | null>(null);
  const [messages, setMessages] = useState<OrderMessage[]>([]);
  const [fileConfig, setFileConfig] = useState<FileConfig | null>(null);
  const [technicians, setTechnicians] = useState<TechnicianOption[]>([]);

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(
    params.get('created') ? 'Order placed, tokens reserved, and original ECU file uploaded securely.' : null,
  );
  const [busy, setBusy] = useState(false);

  // Admin / Tech controls
  const [selectedTechId, setSelectedTechId] = useState('');
  const [selectedStatus, setSelectedStatus] = useState('');
  const [technicalNotes, setTechnicalNotes] = useState('');
  const [rejectReason, setRejectReason] = useState('');
  const [showRejectBox, setShowRejectBox] = useState(false);

  // Result file delivery state
  const [resultFile, setResultFile] = useState<File | null>(null);
  const [resultFileError, setResultFileError] = useState<string | null>(null);
  const [resultUploadProgress, setResultUploadProgress] = useState<number | null>(null);
  const [completionNotes, setCompletionNotes] = useState('');

  // Optional missing original file upload (for older orders without file)
  const [originalFile, setOriginalFile] = useState<File | null>(null);
  const [originalFileError, setOriginalFileError] = useState<string | null>(null);
  const [originalUploadProgress, setOriginalUploadProgress] = useState<number | null>(null);

  // Messaging
  const [newMessage, setNewMessage] = useState('');
  const [sendingMsg, setSendingMsg] = useState(false);

  const load = useCallback(async () => {
    if (!id) return;
    try {
      const res = await get<{ data: Order }>(`/orders/${id}`);
      setOrder(res.data);
      setMessages(res.data.messages ?? []);
      setSelectedTechId(res.data.assigned_to ? String(res.data.assigned_to) : '');
      setSelectedStatus(res.data.status);
      setTechnicalNotes(res.data.technical_notes ?? '');
      setCompletionNotes(res.data.completion_notes ?? '');
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to load order details.');
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    void load();
    void get<{ data: FileConfig }>('/public/file-config').then((r) => setFileConfig(r.data)).catch(() => {});
  }, [load]);

  useEffect(() => {
    if (user?.role === 'admin') {
      void get<{ data: TechnicianOption[] }>('/admin/technicians')
        .then((r) => setTechnicians(r.data))
        .catch(() => {});
    }
  }, [user?.role]);

  if (loading) return <div className="loading-screen">Loading order #{id}…</div>;
  if (!order) {
    return (
      <div className="stack">
        <Link to="/orders" className="link"><ArrowLeft size={16} /> Back to orders</Link>
        <Alert message={error ?? 'Order not found.'} />
      </div>
    );
  }

  const isStaff = user?.role === 'admin' || (user?.role === 'technician' && order.assigned_to === user.id);
  const isAdmin = user?.role === 'admin';
  const isTerminal = ['COMPLETED', 'REJECTED', 'CANCELLED'].includes(order.status);

  const handleDownload = async (type: 'original' | 'result', fallbackName: string) => {
    setError(null);
    try {
      await download(`/orders/${order.id}/files/${type}`, fallbackName);
      if (isAdmin) void load(); // Refresh audit trail
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Download failed.');
    }
  };

  const handleSignedLink = async (type: 'original' | 'result') => {
    setError(null);
    try {
      const res = await get<{ url: string; expires_in_minutes: number }>(`/orders/${order.id}/files/${type}/signed-url`);
      const safeUrl = safeRedirectUrl(res.url);
      if (!safeUrl) {
        throw new Error('Server returned an invalid download URL.');
      }
      window.open(safeUrl, '_blank', 'noopener,noreferrer');
      setNotice(`Temporary signed URL opened (expires in ${res.expires_in_minutes} min).`);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to generate temporary signed URL.');
    }
  };

  const uploadOriginal = async () => {
    if (!originalFile) return;
    setBusy(true);
    setError(null);
    setOriginalUploadProgress(0);
    try {
      const fd = new FormData();
      fd.append('original_file', originalFile);
      await uploadWithProgress(`/orders/${order.id}/files/original`, fd, setOriginalUploadProgress);
      setOriginalFile(null);
      setOriginalUploadProgress(null);
      setNotice('Original ECU file uploaded securely.');
      await load();
    } catch (e) {
      setOriginalUploadProgress(null);
      setError(e instanceof Error ? e.message : 'Original file upload failed.');
    } finally {
      setBusy(false);
    }
  };

  const uploadResult = async () => {
    if (!resultFile) return;
    setBusy(true);
    setError(null);
    setResultUploadProgress(0);
    try {
      const fd = new FormData();
      fd.append('result_file', resultFile);
      await uploadWithProgress(`/orders/${order.id}/files/result`, fd, setResultUploadProgress);
      setResultFile(null);
      setResultUploadProgress(null);
      setNotice('Processed result file uploaded privately. Click "Confirm Delivery" when ready to complete and notify the customer.');
      await load();
    } catch (e) {
      setResultUploadProgress(null);
      setError(e instanceof Error ? e.message : 'Result file upload failed.');
    } finally {
      setBusy(false);
    }
  };

  const confirmDelivery = async () => {
    if (!order.has_result_file && !resultFile) {
      setResultFileError('Please upload the processed result ECU file before confirming delivery.');
      return;
    }

    setBusy(true);
    setError(null);
    setNotice(null);
    setResultFileError(null);

    try {
      if (resultFile) {
        setResultUploadProgress(0);
        const fd = new FormData();
        fd.append('result_file', resultFile);
        if (completionNotes.trim()) fd.append('completion_notes', completionNotes.trim());
        await uploadWithProgress(`/orders/${order.id}/deliver`, fd, setResultUploadProgress);
        setResultFile(null);
        setResultUploadProgress(null);
      } else {
        await post(`/orders/${order.id}/deliver`, {
          completion_notes: completionNotes.trim() || null,
        });
      }
      await Promise.all([load(), refreshWallet()]);
      setNotice('Delivery confirmed! Tokens have been finalized, status is now COMPLETED, and the customer has been notified by email and in-app.');
    } catch (e) {
      setResultUploadProgress(null);
      setError(e instanceof Error ? e.message : 'Delivery confirmation failed.');
    } finally {
      setBusy(false);
    }
  };

  const assignTechnician = async () => {
    if (!selectedTechId) return;
    setBusy(true);
    setError(null);
    try {
      await post(`/orders/${order.id}/assign`, { technician_id: Number(selectedTechId) });
      setNotice('Technician assigned.');
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Failed to assign technician.');
    } finally {
      setBusy(false);
    }
  };

  const updateStatus = async () => {
    if (!selectedStatus || selectedStatus === order.status) return;
    setBusy(true);
    setError(null);
    try {
      await patch(`/orders/${order.id}/status`, { status: selectedStatus });
      setNotice(`Order status updated to ${selectedStatus}.`);
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to update status.');
    } finally {
      setBusy(false);
    }
  };

  const saveTechnicalNotes = async () => {
    setBusy(true);
    setError(null);
    try {
      await patch(`/orders/${order.id}/notes`, { technical_notes: technicalNotes });
      setNotice('Technical notes saved.');
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Unable to save technical notes.');
    } finally {
      setBusy(false);
    }
  };

  const rejectOrder = async () => {
    if (rejectReason.trim().length < 3) {
      setError('Please enter a rejection reason (at least 3 characters).');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await post(`/orders/${order.id}/reject`, { reason: rejectReason.trim() });
      setShowRejectBox(false);
      setRejectReason('');
      setNotice('Order rejected and reserved tokens released.');
      await Promise.all([load(), refreshWallet()]);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Rejection failed.');
    } finally {
      setBusy(false);
    }
  };

  const cancelOrder = async () => {
    setBusy(true);
    setError(null);
    try {
      await post(`/orders/${order.id}/cancel`);
      setNotice('Order cancelled and reserved tokens released.');
      await Promise.all([load(), refreshWallet()]);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Cancellation failed.');
    } finally {
      setBusy(false);
    }
  };

  const sendMessage = async (e: FormEvent) => {
    e.preventDefault();
    if (!newMessage.trim()) return;
    setSendingMsg(true);
    setError(null);
    try {
      const res = await post<{ data: OrderMessage }>(`/orders/${order.id}/messages`, {
        message: newMessage.trim(),
      });
      setMessages((prev) => [...prev, res.data]);
      setNewMessage('');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to send message.');
    } finally {
      setSendingMsg(false);
    }
  };

  return (
    <div className="stack-lg">
      <div className="page-head">
        <div>
          <Link to="/orders" className="link" style={{ marginBottom: 8 }}>
            <ArrowLeft size={15} /> Back to orders
          </Link>
          <span className="eyebrow">ORDER #{order.id}</span>
          <h1>{order.service?.name ?? order.customQuotation?.service_name ?? 'Custom Calibration'}</h1>
          <p className="muted">
            Created {formatDate(order.created_at)}
            {order.vehicle_info ? ` · ${order.vehicle_info}` : ''}
            {order.ecu_type ? ` · ${order.ecu_type}` : ''}
          </p>
        </div>
        <div className="order-badges">
          <Badge value={order.status} />
          <Badge value={order.payment_status} />
          {order.can_see_token_cost && (
            <span className="token-pill"><TokenIcon size={16} /> {order.token_cost} tokens</span>
          )}
        </div>
      </div>

      <Alert kind="error" message={error} />
      <Alert kind="success" message={notice} />
      {order.rejection_reason && (
        <Alert kind="error" message={`Order rejected: ${order.rejection_reason}`} />
      )}

      {/* Customer-facing prominent result download banner */}
      {order.status === 'COMPLETED' && order.has_result_file && (
        <div className="delivery-ready-banner">
          <div className="delivery-ready-info">
            <div className="delivery-ready-icon"><FileCheck2 size={26} /></div>
            <div>
              <strong>Your Processed ECU File Is Ready!</strong>
              <p>
                {order.result_filename} · {formatBytes(order.result_file_size)}
                {order.delivered_at ? ` · Delivered ${formatDate(order.delivered_at)}` : ''}
              </p>
              {order.completion_notes && (
                <div className="completion-notes-box">
                  <span>Completion notes:</span> {order.completion_notes}
                </div>
              )}
            </div>
          </div>
          <Button
            onClick={() => void handleDownload('result', order.result_filename ?? `order-${order.id}-result.bin`)}
          >
            <Download size={17} /> Download Processed File
          </Button>
        </div>
      )}

      <div className="detail-grid">
        {/* LEFT COLUMN */}
        <div className="stack">
          {/* Overview metadata */}
          <Card>
            <div className="card-head">
              <h3>Order &amp; Vehicle Information</h3>
              <span className="security-chip"><ShieldCheck size={13} /> Encrypted Workflow</span>
            </div>
            <div className="info-grid">
              <div>
                <span className="muted small">Customer</span>
                <strong>{order.user?.name ?? '—'}</strong>
                <span className="muted small">{order.user?.email ?? ''}</span>
              </div>
              <div>
                <span className="muted small">Vehicle</span>
                <strong>{order.vehicle_info ?? '—'}</strong>
              </div>
              <div>
                <span className="muted small">ECU Type</span>
                <strong><Cpu size={14} style={{ verticalAlign: 'text-bottom', marginRight: 4 }} />{order.ecu_type ?? 'Not specified'}</strong>
              </div>
              <div>
                <span className="muted small">Requested Service</span>
                <strong>{order.service?.name ?? order.customQuotation?.service_name ?? 'Custom'}</strong>
              </div>
              <div>
                <span className="muted small">Assigned Technician</span>
                <strong>{order.technician?.name ?? 'Unassigned'}</strong>
              </div>
              {order.can_see_token_cost && (
                <div>
                  <span className="muted small">Token Cost</span>
                  <strong className="red-text"><TokenIcon size={15} /> {order.token_cost} tokens</strong>
                </div>
              )}
            </div>
            {order.notes && (
              <div className="order-notes" style={{ marginTop: 14 }}>
                <strong className="small">Customer notes:</strong>
                <p style={{ marginTop: 4 }}>{order.notes}</p>
              </div>
            )}
          </Card>

          {/* File Exchange Card */}
          <Card>
            <div className="card-head">
              <h3><Lock size={17} /> Secure ECU File Exchange</h3>
              <span className="muted small">Private storage · Logged downloads</span>
            </div>

            <div className="file-box">
              <div className="file-box-head">
                <div className="file-box-title">
                  <FileCode2 size={20} className="red-text" />
                  <div>
                    <strong>Original ECU File</strong>
                    <span className="muted small">
                      {order.has_original_file
                        ? `${order.original_filename ?? 'original.bin'} · ${formatBytes(order.original_file_size)}`
                        : 'No original file uploaded yet'}
                    </span>
                  </div>
                </div>
                {order.has_original_file && (
                  <div className="file-box-actions">
                    <Button
                      variant="secondary"
                      onClick={() => void handleDownload('original', order.original_filename ?? `order-${order.id}-original.bin`)}
                    >
                      <Download size={15} /> Download
                    </Button>
                    <Button
                      variant="ghost"
                      title="Open temporary signed URL"
                      onClick={() => void handleSignedLink('original')}
                    >
                      <ExternalLink size={15} />
                    </Button>
                  </div>
                )}
              </div>
              {order.has_original_file && order.original_file_sha256 && (
                <div className="sha-line">
                  SHA-256: <code>{order.original_file_sha256.slice(0, 24)}…</code> · Preserved permanently
                </div>
              )}
              {!order.has_original_file && (user?.role === 'customer' || isAdmin) && !isTerminal && (
                <div style={{ marginTop: 12 }}>
                  <FileDropzone
                    file={originalFile}
                    onSelect={setOriginalFile}
                    config={fileConfig}
                    progress={originalUploadProgress}
                    disabled={busy}
                    error={originalFileError}
                    onError={setOriginalFileError}
                  />
                  {originalFile && (
                    <Button style={{ marginTop: 10 }} disabled={busy} onClick={() => void uploadOriginal()}>
                      Upload Original File
                    </Button>
                  )}
                </div>
              )}
            </div>

            <div className="file-box" style={{ marginTop: 12 }}>
              <div className="file-box-head">
                <div className="file-box-title">
                  <FileCheck2 size={20} style={{ color: order.has_result_file ? '#15803d' : '#9ca3af' }} />
                  <div>
                    <strong>Processed Result File</strong>
                    <span className="muted small">
                      {order.has_result_file
                        ? `${order.result_filename ?? 'result.bin'} · ${formatBytes(order.result_file_size)}`
                        : 'Pending specialist calibration'}
                    </span>
                  </div>
                </div>
                {order.has_result_file && (
                  <div className="file-box-actions">
                    <Button
                      variant={order.status === 'COMPLETED' ? 'primary' : 'secondary'}
                      onClick={() => void handleDownload('result', order.result_filename ?? `order-${order.id}-result.bin`)}
                    >
                      <Download size={15} /> Download
                    </Button>
                    <Button
                      variant="ghost"
                      title="Open temporary signed URL"
                      onClick={() => void handleSignedLink('result')}
                    >
                      <ExternalLink size={15} />
                    </Button>
                  </div>
                )}
              </div>
              {order.has_result_file && order.result_file_sha256 && (
                <div className="sha-line">
                  SHA-256: <code>{order.result_file_sha256.slice(0, 24)}…</code>
                  {order.result_file_uploaded_at ? ` · Uploaded ${formatDate(order.result_file_uploaded_at)}` : ''}
                </div>
              )}
            </div>
          </Card>

          {/* DEDICATED DELIVER PROCESSED FILE SECTION (Admin / Assigned Tech) */}
          {isStaff && !isTerminal && (
            <Card className="deliver-card">
              <div className="card-head">
                <h3><FileCheck2 size={19} className="red-text" /> Deliver Processed File</h3>
                <Badge value={order.has_result_file ? 'SUCCEEDED' : 'PENDING'} />
              </div>
              <p className="muted small" style={{ marginBottom: 14 }}>
                Process the original ECU dump externally using your professional tuning software, then upload the resulting file here. Confirming delivery verifies the file exists, finalizes the token deduction, sets the order to <strong>COMPLETED</strong>, and notifies the customer by email and in-app.
              </p>

              <FileDropzone
                file={resultFile}
                onSelect={setResultFile}
                config={fileConfig}
                progress={resultUploadProgress}
                disabled={busy}
                label={order.has_result_file ? 'Replace staged result file (optional)' : 'Drop processed result ECU file here'}
                error={resultFileError}
                onError={setResultFileError}
              />

              {resultFile && (
                <div className="row-actions" style={{ marginTop: 10 }}>
                  <Button variant="secondary" disabled={busy} onClick={() => void uploadResult()}>
                    Upload File Only
                  </Button>
                  <span className="muted small">or click Confirm Delivery below to upload &amp; complete in one step.</span>
                </div>
              )}

              <div style={{ marginTop: 14 }}>
                <Label>Completion notes (visible to customer, optional)</Label>
                <textarea
                  rows={3}
                  disabled={busy}
                  value={completionNotes}
                  onChange={(e) => setCompletionNotes(e.target.value)}
                  placeholder="Summary of changes, checksum status, dyno/flashing advice…"
                />
              </div>

              <div className="row-actions">
                <Button
                  disabled={busy || (!order.has_result_file && !resultFile)}
                  onClick={() => void confirmDelivery()}
                >
                  <CheckCircle2 size={16} />
                  {busy ? 'Processing delivery…' : 'Confirm Delivery'}
                </Button>
              </div>
            </Card>
          )}

          {/* Conversation / Messaging */}
          <Card>
            <div className="card-head">
              <h3><MessageSquare size={18} /> Order Conversation ({messages.length})</h3>
              <span className="muted small">Customers &amp; calibration team</span>
            </div>

            <div className="msg-list">
              {messages.length === 0 ? (
                <p className="muted small" style={{ padding: '12px 0' }}>
                  No messages yet. Ask a question or share additional technical details below.
                </p>
              ) : (
                messages.map((m) => {
                  const mine = m.user_id === user?.id;
                  return (
                    <div key={m.id} className={`msg-bubble ${mine ? 'mine' : ''}`}>
                      <div className="msg-meta">
                        <strong>{m.user?.name ?? 'User'}</strong>
                        <span className={`role-pill role-${m.user?.role ?? 'customer'}`}>{m.user?.role ?? ''}</span>
                        <span className="muted small">{formatDate(m.created_at)}</span>
                      </div>
                      <p>{m.message}</p>
                    </div>
                  );
                })
              )}
            </div>

            <form onSubmit={sendMessage} className="msg-form">
              <textarea
                rows={2}
                value={newMessage}
                onChange={(e) => setNewMessage(e.target.value)}
                placeholder="Write a message or request additional info…"
                disabled={sendingMsg}
              />
              <Button type="submit" disabled={sendingMsg || !newMessage.trim()}>
                <Send size={15} /> {sendingMsg ? 'Sending…' : 'Send'}
              </Button>
            </form>
          </Card>
        </div>

        {/* RIGHT COLUMN */}
        <div className="stack">
          {/* Admin / Staff Management Controls */}
          {isStaff && !isTerminal && (
            <Card>
              <h3><UserCheck size={18} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />Order Management</h3>

              {isAdmin && (
                <div className="stack" style={{ marginTop: 14 }}>
                  <div>
                    <Label>Assign technician</Label>
                    <div className="inline-form">
                      <select value={selectedTechId} onChange={(e) => setSelectedTechId(e.target.value)}>
                        <option value="">Select technician…</option>
                        {technicians.map((t) => (
                          <option key={t.id} value={t.id}>{t.name} ({t.email})</option>
                        ))}
                      </select>
                      <Button variant="secondary" disabled={busy || !selectedTechId} onClick={() => void assignTechnician()}>
                        Assign
                      </Button>
                    </div>
                  </div>
                </div>
              )}

              <div className="stack" style={{ marginTop: 14 }}>
                <div>
                  <Label>Order status</Label>
                  <div className="inline-form">
                    <select value={selectedStatus} onChange={(e) => setSelectedStatus(e.target.value)}>
                      <option value="PENDING">PENDING</option>
                      <option value="ASSIGNED">ASSIGNED</option>
                      <option value="PROCESSING">PROCESSING</option>
                    </select>
                    <Button
                      variant="secondary"
                      disabled={busy || selectedStatus === order.status}
                      onClick={() => void updateStatus()}
                    >
                      Update
                    </Button>
                  </div>
                </div>

                <div>
                  <Label>Internal technical notes (staff only)</Label>
                  <textarea
                    rows={4}
                    value={technicalNotes}
                    onChange={(e) => setTechnicalNotes(e.target.value)}
                    placeholder="Private engineering notes, software version, checksum tool…"
                  />
                  <Button
                    variant="secondary"
                    style={{ marginTop: 8 }}
                    disabled={busy}
                    onClick={() => void saveTechnicalNotes()}
                  >
                    Save Technical Notes
                  </Button>
                </div>

                {isAdmin && (
                  <div style={{ borderTop: '1px solid var(--border)', paddingTop: 14 }}>
                    {!showRejectBox ? (
                      <Button variant="danger" full onClick={() => setShowRejectBox(true)}>
                        <XCircle size={15} /> Reject Order &amp; Release Tokens
                      </Button>
                    ) : (
                      <div className="stack">
                        <Label>Rejection reason (required)</Label>
                        <textarea
                          rows={2}
                          value={rejectReason}
                          onChange={(e) => setRejectReason(e.target.value)}
                          placeholder="Explain why the order is rejected…"
                        />
                        <div className="row-actions" style={{ marginTop: 0 }}>
                          <Button variant="danger" disabled={busy} onClick={() => void rejectOrder()}>
                            Confirm Reject
                          </Button>
                          <Button variant="ghost" onClick={() => setShowRejectBox(false)}>Cancel</Button>
                        </div>
                      </div>
                    )}
                  </div>
                )}
              </div>
            </Card>
          )}

          {/* Customer Cancellation */}
          {user?.role === 'customer' && ['PENDING', 'ASSIGNED'].includes(order.status) && (
            <Card>
              <h3>Need to cancel?</h3>
              <p className="muted small" style={{ margin: '8px 0 12px' }}>
                Your reserved tokens will be released immediately back to your available balance.
              </p>
              <Button variant="danger" full disabled={busy} onClick={() => void cancelOrder()}>
                Cancel order &amp; release tokens
              </Button>
            </Card>
          )}

          {/* Audit / Security Log (Admin only) */}
          {isAdmin && order.audit_logs && (
            <Card>
              <div className="card-head">
                <h3>Security &amp; Activity Log</h3>
              </div>
              {order.audit_logs.length === 0 ? (
                <p className="muted small">No logged events for this order yet.</p>
              ) : (
                <div className="audit-timeline">
                  {order.audit_logs.map((log) => (
                    <div key={log.id} className="audit-entry">
                      <div className="audit-entry-top">
                        <code>{log.action}</code>
                        <span className="muted small">{formatDate(log.created_at)}</span>
                      </div>
                      <p className="small">{log.reason}</p>
                      <span className="muted small">By: {log.actor?.name ?? 'System'}</span>
                    </div>
                  ))}
                </div>
              )}
            </Card>
          )}

          {/* Customer completion notes readout if no banner or also nice summary */}
          {order.status === 'COMPLETED' && order.completion_notes && (
            <Card>
              <h3>Completion Notes</h3>
              <p style={{ marginTop: 8 }}>{order.completion_notes}</p>
              {order.delivered_at && (
                <p className="muted small" style={{ marginTop: 8 }}>
                  Delivered {formatDate(order.delivered_at)}
                </p>
              )}
            </Card>
          )}
        </div>
      </div>
    </div>
  );
}
