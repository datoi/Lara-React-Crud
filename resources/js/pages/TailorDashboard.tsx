import { useState, useEffect, useCallback } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import { CheckCircle, X, Clock, XCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { DashboardHeader } from '../components/tailor/DashboardHeader';
import { StatsCards } from '../components/tailor/StatsCards';
import { OrdersList, type TailorOrder } from '../components/tailor/OrdersList';
import { AvailableDesigns } from '../components/tailor/AvailableDesigns';
import { SentEstimates } from '../components/tailor/SentEstimates';
import { OrderTabs, type OrderTab } from '../components/tailor/OrderTabs';
import { ProductManager, type TailorProductFull } from '../components/tailor/ProductManager';
import { ListingFeesCard } from '../components/tailor/ListingFeesCard';
import { TailorProfileEditor } from '../components/tailor/TailorProfileEditor';
import { WorkPreferencesCard } from '../components/tailor/WorkPreferencesCard';
import { OnboardingPanel } from '../components/tailor/OnboardingPanel';
import { ChangePassword } from '../components/ChangePassword';
import { DashboardSkeleton } from '../components/skeletons/DashboardSkeleton';
import { getAuthUser, getAuthToken, clearAuth, updateAuthUser } from '../hooks/useAuth';
import { Link, useNavigate } from 'react-router';
import { Button } from '../components/ui/button';
import { TAILOR_HOME } from '../lib/tailorAccess';

export default function TailorDashboard() {
    const { t } = useTranslation();
    const [user, setUser] = useState(getAuthUser());
    const token = getAuthToken();

    const [orders,   setOrders]   = useState<TailorOrder[]>([]);
    const [orderTab, setOrderTab] = useState<OrderTab>('new');
    const [newCount, setNewCount] = useState<number | null>(null);
    const [sentCount, setSentCount] = useState<number | null>(null);
    const [products, setProducts] = useState<TailorProductFull[]>([]);
    const [loadingOrders,   setLoadingOrders]   = useState(true);
    const [loadingProducts, setLoadingProducts] = useState(true);
    const [avgRating,       setAvgRating]       = useState<number | null>(null);
    const [reviewsCount,    setReviewsCount]    = useState(0);
    const [profileComplete, setProfileComplete] = useState(false);
    const [statsError,      setStatsError]      = useState(false);

    // Lifted modal state — lets OnboardingPanel open the add-product modal
    const [openAddModal, setOpenAddModal] = useState(false);

    // Lifted profile editor expanded state — lets OnboardingPanel open it
    const [profileEditorOpen, setProfileEditorOpen] = useState(false);

    // Post-add success toast
    const [productJustAdded, setProductJustAdded] = useState(false);

    // ─── Fetch orders ─────────────────────────────────────────────────────────
    const fetchOrders = useCallback(async () => {
        if (!token) { setLoadingOrders(false); return; }
        try {
            const res = await fetch('/api/tailor/orders', {
                headers: { 'Authorization': `Bearer ${token}`, 'Accept': 'application/json' },
            });
            if (res.ok) setOrders((await res.json()).orders ?? []);
        } finally {
            setLoadingOrders(false);
        }
    }, [token]);

    // ─── Fetch products ───────────────────────────────────────────────────────
    const fetchProducts = useCallback(async () => {
        if (!token) { setLoadingProducts(false); return; }
        try {
            const res = await fetch('/api/tailor/products', {
                headers: { 'Authorization': `Bearer ${token}`, 'Accept': 'application/json' },
            });
            if (res.ok) setProducts((await res.json()).products ?? []);
        } finally {
            setLoadingProducts(false);
        }
    }, [token]);

    useEffect(() => {
        fetchOrders();
        fetchProducts();
        if (token) {
            fetch('/api/tailor/stats', {
                headers: { 'Authorization': `Bearer ${token}`, 'Accept': 'application/json' },
            })
                .then(r => { if (!r.ok) throw new Error('stats'); return r.json(); })
                .then(d => {
                    setAvgRating(d.avg_rating ?? null);
                    setReviewsCount(d.reviews_count ?? 0);
                    setProfileComplete(d.profile_complete ?? false);
                })
                .catch(() => { setStatsError(true); });
        }
    }, [fetchOrders, fetchProducts, token]);

    // ─── Status update ────────────────────────────────────────────────────────
    const handleStatusChange = async (orderId: number, status: string, photos?: string[]): Promise<void> => {
        if (!token) return;
        const res = await fetch(`/api/tailor/orders/${orderId}/status`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${token}`,
                'Accept': 'application/json',
            },
            body: JSON.stringify(photos ? { status, photos } : { status }),
        });
        if (!res.ok) throw new Error('Failed to update status');
        const updated = (await res.json()).order as TailorOrder | undefined;
        setOrders(prev => prev.map(o =>
            o.id === orderId ? (updated ?? { ...o, status: status as TailorOrder['status'] }) : o
        ));
    };

    const handleOrderUpdated = (updated: TailorOrder) => {
        setOrders(prev => prev.map(o => (o.id === updated.id ? updated : o)));
    };

    // ─── Product added ────────────────────────────────────────────────────────
    const handleProductAdded = (p: TailorProductFull) => {
        setProducts(prev => [p, ...prev]);
        setProductJustAdded(true);
        setTimeout(() => setProductJustAdded(false), 6000);
    };

    // ─── Stats ────────────────────────────────────────────────────────────────
    const revenue      = orders.reduce((sum, o) => sum + (o.total ?? 0), 0);
    const activeOrders = orders.filter(o => !['delivered', 'cancelled'].includes(o.status)).length;
    const stats = { revenue, activeOrders, productsListed: products.length, avgRating, reviewsCount };

    // ─── Setup state ──────────────────────────────────────────────────────────
    const setupComplete = profileComplete && products.length >= 3;

    const scrollToProfile = () => {
        setProfileEditorOpen(true);

    };

    const greeting = user ? user.first_name : t('tailorDashboard.tailorFallback');
    const navigate = useNavigate();

    // ─── Approval status polling ─────────────────────────────────────────────
    // Tailors sitting on the pending/rejected gate have no other way to learn
    // their status changed — there's no re-login trigger, so poll /api/me.
    const approvalStatus = user?.approval_status;
    useEffect(() => {
        if (!token || (approvalStatus !== 'pending' && approvalStatus !== 'rejected')) return;

        const controller = new AbortController();
        const checkStatus = async () => {
            try {
                const res = await fetch('/api/me', {
                    headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.user && data.user.approval_status !== approvalStatus) {
                    updateAuthUser(data.user);
                    setUser(data.user);
                }
            } catch (e) {
                if (e instanceof DOMException && e.name === 'AbortError') return;
            }
        };

        const id = setInterval(checkStatus, 15_000);
        return () => {
            clearInterval(id);
            controller.abort();
        };
    }, [token, approvalStatus]);

    // ─── Approval gate ────────────────────────────────────────────────────────
    if (user?.approval_status === 'pending') {
        return (
            <div className="tailor-dashboard-page min-h-screen bg-[var(--store-paper)] flex flex-col">
                <nav className="bg-white border-b border-slate-200">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
                        <Link to={TAILOR_HOME} className="text-2xl font-bold text-slate-900 hover:text-slate-700 transition-colors">Kere</Link>
                        <button onClick={() => { clearAuth(); navigate('/'); }} className="text-sm text-slate-500 hover:text-slate-900 transition-colors">
                            {t('tailorComponents.signOut')}
                        </button>
                    </div>
                </nav>
                <div className="flex-1 flex items-center justify-center py-16 px-4">
                    <motion.div initial={{ opacity: 0, y: 20 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.5 }} className="max-w-md w-full text-center">
                        <div className="w-16 h-16 bg-brand/10 rounded-full flex items-center justify-center mx-auto mb-6">
                            <Clock className="w-8 h-8 text-brand" />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 mb-3">{t('tailorDashboard.pendingTitle')}</h1>
                        <p className="text-slate-500 leading-relaxed mb-8">{t('tailorDashboard.pendingDesc')}</p>
                        <p className="text-xs text-slate-400">{t('tailorDashboard.pendingContact')}</p>
                    </motion.div>
                </div>
            </div>
        );
    }

    if (user?.approval_status === 'rejected') {
        return (
            <div className="tailor-dashboard-page min-h-screen bg-[var(--store-paper)] flex flex-col">
                <nav className="bg-white border-b border-slate-200">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
                        <Link to={TAILOR_HOME} className="text-2xl font-bold text-slate-900 hover:text-slate-700 transition-colors">Kere</Link>
                        <button onClick={() => { clearAuth(); navigate('/'); }} className="text-sm text-slate-500 hover:text-slate-900 transition-colors">
                            {t('tailorComponents.signOut')}
                        </button>
                    </div>
                </nav>
                <div className="flex-1 flex items-center justify-center py-16 px-4">
                    <motion.div initial={{ opacity: 0, y: 20 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.5 }} className="max-w-md w-full text-center">
                        <div className="w-16 h-16 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-6">
                            <XCircle className="w-8 h-8 text-slate-500" />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 mb-3">{t('tailorDashboard.rejectedTitle')}</h1>
                        <p className="text-slate-500 leading-relaxed mb-8">{t('tailorDashboard.rejectedDesc')}</p>
                        {/* A rejected tailor can do nothing signed in, and every
                            other page sends a tailor back here — so the way out is
                            out of the account, not a link that lands on this page. */}
                        <Button onClick={() => { clearAuth(); navigate('/'); }} className="mx-auto">
                            {t('tailorDashboard.rejectedSignOutHome')}
                        </Button>
                    </motion.div>
                </div>
            </div>
        );
    }

    return (
        <div className="tailor-dashboard-page min-h-screen bg-[var(--store-paper)] text-[#2a1418]">
            <DashboardHeader />

            {/* ── Post-add success toast ── */}
            <AnimatePresence>
                {productJustAdded && (
                    <motion.div
                        initial={{ opacity: 0, y: -12 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -12 }}
                        transition={{ duration: 0.25 }}
                        className="fixed top-20 left-1/2 -translate-x-1/2 z-50 bg-[#111111] text-white text-sm font-medium px-5 py-3 rounded-lg shadow-lg flex items-center gap-2.5 max-w-sm w-full mx-4"
                    >
                        <CheckCircle className="w-4 h-4 text-slate-300 shrink-0" />
                        <span className="flex-1">{t('tailorDashboard.productLive')}</span>
                        <button onClick={() => setProductJustAdded(false)} className="text-slate-300 hover:text-white transition-colors ml-1">
                            <X className="w-4 h-4" />
                        </button>
                    </motion.div>
                )}
            </AnimatePresence>

            <main className="studio-content">
                {/* Greeting */}
                <motion.div
                    initial={{ opacity: 0, y: 12 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.3 }}
                >
                    <h1 className="font-serif text-[clamp(1.5rem,2.5vw,2.25rem)] font-medium leading-[1.02] tracking-normal text-[#111111]">
                        {t('tailorDashboard.welcomeBack', { name: greeting })}
                    </h1>
                </motion.div>

                <section aria-label={t('studio.businessSummary')}>
                    {loadingOrders || loadingProducts ? <DashboardSkeleton /> : <StatsCards stats={stats} statsError={statsError} />}
                </section>

                {/* ── Edit Profile ── */}
                <motion.div
                    id="profile-section"
                    initial={{ opacity: 0, y: 12 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.3, delay: 0.35 }}
                >
                    {token && user && (
                        <>
                            <TailorProfileEditor
                                name={`${user?.first_name ?? ''} ${user?.last_name ?? ''}`}
                                complete={profileComplete}
                                token={token}
                                tailorId={user.id}
                                expanded={profileEditorOpen}
                                onExpandedChange={setProfileEditorOpen}
                                onSaved={(complete) => setProfileComplete(complete)}
                            />
                        </>
                    )}
                </motion.div>

                {/* ── What work they want: asked until answered ── */}
                <WorkPreferencesCard />

                {!loadingProducts && !setupComplete && (
                    <OnboardingPanel profileComplete={profileComplete} productsCount={products.length} onAddProduct={() => document.getElementById('products-section')?.scrollIntoView({ behavior: 'smooth' })} onEditProfile={scrollToProfile} />
                )}

                {/* ── Monthly listing fees: shows nothing while they are off ── */}
                {!loadingProducts && <ListingFeesCard refreshKey={products.length} />}

                {/* ── Products ── */}
                {!loadingOrders && (
                    <motion.div
                        id="products-section"
                        initial={{ opacity: 0, y: 12 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.3, delay: 0.25 }}
                    >
                        {!loadingProducts && (
                            <ProductManager
                                products={products}
                                onProductAdded={handleProductAdded}
                                externalOpen={openAddModal}
                                onExternalClose={() => setOpenAddModal(false)}
                            />
                        )}
                    </motion.div>
                )}

                {/* ── Work: new requests, sent estimates, my orders ── */}
                <motion.div
                    initial={{ opacity: 0, y: 12 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.5, delay: 0.1 }}
                >
                    <OrderTabs
                        active={orderTab}
                        onChange={setOrderTab}
                        counts={{
                            new: newCount,
                            sent: sentCount,
                            mine: loadingOrders ? null : orders.filter(o => o.status !== 'delivered' && o.status !== 'cancelled').length,
                        }}
                        panels={{
                            new: <AvailableDesigns onCount={setNewCount} />,
                            sent: <SentEstimates active={orderTab === 'sent'} onCount={setSentCount} onShowMine={() => setOrderTab('mine')} />,
                            mine: loadingOrders
                                ? <DashboardSkeleton />
                                : <OrdersList orders={orders} onStatusChange={handleStatusChange} onOrderUpdated={handleOrderUpdated} />,
                        }}
                    />
                </motion.div>

                <ChangePassword />
            </main>
        </div>
    );
}
