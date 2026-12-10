import { useState, useEffect } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import { X, Loader2, MessageCircle, Package } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DesignSpecList, { readProductName, readSpec } from '../DesignSpecList';
import { Button } from '../ui/button';
import { OrderChat, countOthersMessages } from '../OrderChat';
import { getAuthUser, getAuthToken } from '../../hooks/useAuth';
import { MeasurementList } from '../measurements/MeasurementList';
import { measurementLabelKey } from '../../lib/measurements';
import { ProductImage } from '../marketplace/ProductImage';
import { formatCalendarDay } from '../../lib/dates';
import { FinishWithPhotos, RemodelSteps } from './RemodelSteps';

// ─── Module-level status label map ────────────────────────────────────────────

const STATUS_LABEL_KEYS: Record<string, string> = {
    pending:    'tailorComponents.statusPending',
    processing: 'tailorComponents.statusInProgress',
    finished:   'tailorComponents.statusFinished',
    shipped:    'tailorComponents.statusShipped',
    delivered:  'tailorComponents.statusDelivered',
    cancelled:  'tailorComponents.statusCancelled',
};

// ─── Types ────────────────────────────────────────────────────────────────────

interface OrderItem {
    id: number;
    product_name: string;
    product_image: string | null;
    color: string | null;
    size: string | null;
    quantity: number;
    price: number;
    cm_measurements: Record<string, string> | null;
    customization_note: string | null;
}

interface CustomDesign {
    garmentType?: string | null;
    style?: string;
    accentColor?: string;
    components?: { neckline?: string; sleeves?: string; length?: string };
    details?: string[];
    notes?: string;
    height?: string;
    clothingType?: string | null;
    subcategory?: string | null;
    length?: string;
    sleeves?: string;
    neckline?: string;
    fabric?: string;
    baseColor?: string;
    lighterShade?: string;
    darkerShade?: string;
    additionalColor?: string;
    textureMaterial?: string;
    sizeStandard?: string;
    sizeCm?: Record<string, string>;
    designElements?: { cuts?: string[]; height?: string; customNotes?: string };
    // upload flow shape
    garment_type?: string | null;
    design_file_url?: string | null;
    measurements?: Record<string, number | string>;
    // remodel shape
    change_request?: string;
    remodel_images?: string[];
    customization_request?: string;
    tailor_notes?: string;
    /** Studio configuration: raw ids plus a readable spec snapshot */
    customization?: unknown;
}

export interface TailorOrder {
    id: number;
    order_number: string;
    order_type: 'marketplace' | 'custom' | 'remodel';
    status: 'pending' | 'processing' | 'finished' | 'shipped' | 'delivered' | 'cancelled';
    /** The order's total; on a remodel, the tailor's own estimate (null when they never sent one) */
    total: number | null;
    created_at: string;
    /** Calendar day (`YYYY-MM-DD`) the customer would like it ready by */
    needed_by: string | null;
    payment_status: string;
    /** A remodel paid online, following the courier and photo steps */
    paid_remodel: boolean;
    /** A remodel or design order paid in halves: starts after the first half, finishes with photos */
    paid_online: boolean;
    due_date: string | null;
    proposed_due_date: string | null;
    picked_up_at: string | null;
    received_at: string | null;
    intake_photos: string[];
    intake_notes: string | null;
    finished_photos: string[];
    shipped_at: string | null;
    measurements_purged: boolean;
    customer: { name: string };
    items: OrderItem[];
    custom_design_data: CustomDesign | null;
}

type StatusChange = (orderId: number, status: string, photos?: string[]) => Promise<void>;

interface OrdersListProps {
    orders: TailorOrder[];
    onStatusChange?: StatusChange;
    /** The server sent back a fresher copy of an order. */
    onOrderUpdated?: (order: TailorOrder) => void;
}

// ─── Status config ────────────────────────────────────────────────────────────

const STATUS_CLASSES: Record<string, string> = {
    pending:    'bg-slate-100 text-slate-600 border-slate-200',
    processing: 'bg-slate-100 text-slate-700 border-slate-200',
    finished:   'bg-slate-50 text-slate-900 border-slate-200',
    shipped:    'bg-slate-100 text-slate-700 border-slate-200',
    delivered:  'bg-slate-900 text-white border-slate-900',
    cancelled:  'bg-slate-100 text-slate-500 border-slate-200',
};

// ─── Spec row ─────────────────────────────────────────────────────────────────

function SpecRow({ label, value }: { label: string; value?: string | null }) {
    if (!value) return null;
    return (
        <div className="flex justify-between items-start gap-4 py-2 border-b border-slate-100 last:border-0">
            <span className="text-xs text-slate-500 flex-shrink-0">{label}</span>
            <span className="text-xs font-medium text-slate-900 text-right">{value}</span>
        </div>
    );
}

// ─── Order detail modal ───────────────────────────────────────────────────────

function OrderDetailModal({ order, onClose, onStatusChange, onOrderUpdated, currentUserId, initialTab = 'details' }: {
    order: TailorOrder;
    onClose: () => void;
    onStatusChange?: StatusChange;
    onOrderUpdated: (order: TailorOrder) => void;
    currentUserId: number;
    initialTab?: 'details' | 'messages';
}) {
    const { t } = useTranslation();

    const statusClasses = STATUS_CLASSES[order.status] ?? STATUS_CLASSES.pending;
    const statusLabel   = t(STATUS_LABEL_KEYS[order.status] ?? STATUS_LABEL_KEYS.pending);
    const isCustom = order.order_type === 'custom';
    // A remodel carries its brief in custom_design_data like a custom order, but
    // no line items — it used to fall through to the item list and show nothing.
    const isRemodel = order.order_type === 'remodel';
    const cd = order.custom_design_data;

    const [actioning,  setActioning]  = useState<string | null>(null);
    const [actionErr,  setActionErr]  = useState(false);
    const [activeTab,  setActiveTab]  = useState<'details' | 'messages'>(initialTab);
    const [unreadCount, setUnreadCount] = useState(0);

    const handleAction = async (newStatus: string, photos?: string[]) => {
        if (!onStatusChange || actioning) return;
        setActioning(newStatus);
        setActionErr(false);
        try {
            await onStatusChange(order.id, newStatus, photos);
            onClose();
        } catch {
            setActionErr(true);
            setTimeout(() => setActionErr(false), 4000);
        } finally {
            setActioning(null);
        }
    };

    const isFinal = order.status !== 'pending' && order.status !== 'processing';
    // An order paid in halves starts once the first half is paid; a paid
    // remodel also once the garment has arrived and been photographed.
    const awaitingPayment = order.paid_online && order.payment_status === 'unpaid';
    const awaitingGarment = order.paid_remodel && !order.received_at;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            {/* Backdrop */}
            <motion.div
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                exit={{ opacity: 0 }}
                className="absolute inset-0 bg-slate-900/50 backdrop-blur-sm"
                onClick={onClose}
            />

            {/* Modal */}
            <motion.div
                initial={{ opacity: 0, scale: 0.96, y: 16 }}
                animate={{ opacity: 1, scale: 1, y: 0 }}
                exit={{ opacity: 0, scale: 0.96, y: 16 }}
                transition={{ duration: 0.2 }}
                className="kere-modal relative z-10 bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-xl max-h-[90vh] overflow-y-auto"
            >
                {/* Header */}
                <div className="flex items-start justify-between gap-4 p-6 border-b border-slate-100">
                    <div>
                        <div className="flex items-center gap-2 mb-1">
                            <span className="text-xs font-mono text-slate-500">{order.order_number}</span>
                            <span className={`inline-flex items-center text-xs font-medium px-2 py-0.5 rounded-full border ${statusClasses}`}>
                                {statusLabel}
                            </span>
                            <span className={`inline-flex items-center text-xs font-medium px-2 py-0.5 rounded-full border ${
                                isCustom || isRemodel
                                    ? 'bg-slate-800 text-white border-slate-700'
                                    : 'bg-slate-50 text-slate-600 border-slate-200'
                            }`}>
                                {isRemodel ? t('tailorComponents.remodelBadge') : isCustom ? t('tailorComponents.customDesignBadge') : t('tailorComponents.marketplaceBadge')}
                            </span>
                        </div>
                        <p className="font-bold text-slate-900">{order.customer.name}</p>
                    </div>
                    <button
                        onClick={onClose}
                        className="w-8 h-8 rounded-lg flex items-center justify-center hover:bg-slate-100 transition-colors flex-shrink-0"
                    >
                        <X className="w-4 h-4 text-slate-500" />
                    </button>
                </div>

                {/* Tabs */}
                <div className="flex border-b border-slate-100">
                    <button
                        onClick={() => setActiveTab('details')}
                        className={`flex-1 py-3 text-sm font-medium transition-colors cursor-pointer ${
                            activeTab === 'details'
                                ? 'text-brand border-b-2 border-brand'
                                : 'text-slate-400 hover:text-slate-600'
                        }`}
                    >
                        {t('chat.tabDetails')}
                    </button>
                    <button
                        onClick={() => setActiveTab('messages')}
                        className={`relative flex-1 py-3 text-sm font-medium transition-colors cursor-pointer ${
                            activeTab === 'messages'
                                ? 'text-brand border-b-2 border-brand'
                                : 'text-slate-400 hover:text-slate-600'
                        }`}
                    >
                        {t('chat.tabMessages')}
                        {unreadCount > 0 && (
                            <span className="absolute top-2.5 right-6 min-w-[18px] h-[18px] bg-brand text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1">
                                {unreadCount}
                            </span>
                        )}
                    </button>
                </div>

                {/* Details tab */}
                <div className={activeTab === 'details' ? 'block' : 'hidden'}>
                    <div className="p-6 space-y-5">
                        {/* Marketplace order details */}
                        {order.order_type === 'marketplace' && order.items.map(item => (
                            <div key={item.id} className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                {/* Product image */}
                                {item.product_image ? (
                                    <img
                                        src={item.product_image}
                                        alt={item.product_name}
                                        className="w-full max-h-64 object-contain rounded-lg mb-4 border border-slate-100 bg-slate-50"
                                    />
                                ) : (
                                    <div className="w-full h-28 bg-slate-100 rounded-lg mb-4 flex items-center justify-center">
                                        <Package className="w-8 h-8 text-slate-300" />
                                    </div>
                                )}
                                <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
                                    {t('tailorComponents.productDetailsSection')}
                                </div>
                                <SpecRow label={t('tailorComponents.specProduct')}  value={item.product_name} />
                                <SpecRow label={t('tailorComponents.specQuantity')} value={String(item.quantity)} />
                                <SpecRow label={t('tailorComponents.specSize')}     value={item.size} />
                                {item.color && (
                                    <div className="flex justify-between items-center py-2 border-b border-slate-100">
                                        <span className="text-xs text-slate-500">{t('tailorComponents.specColor')}</span>
                                        <div className="flex items-center gap-2">
                                            <div className="w-4 h-4 rounded-full border border-slate-200" style={{ backgroundColor: item.color }} />
                                            <span className="text-xs font-mono text-slate-700">{item.color}</span>
                                        </div>
                                    </div>
                                )}
                                {item.customization_note && (
                                    <div className="mt-3">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-1">
                                            {t('tailorComponents.customizationNote')}
                                        </div>
                                        <p className="text-xs text-slate-700 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2 leading-relaxed whitespace-pre-wrap">
                                            {item.customization_note}
                                        </p>
                                    </div>
                                )}
                                {/* A standard size is fit information in itself; with neither
                                    size nor measurements, the tailor is told to ask. */}
                                {(Object.keys(item.cm_measurements ?? {}).length > 0 || !item.size) && (
                                    <div className="mt-3">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.measurementsCm')}
                                        </div>
                                        <MeasurementList values={item.cm_measurements} emptyText={t('measurements.noneProvided')} />
                                    </div>
                                )}
                            </div>
                        ))}

                        {/* Remodel: the customer's garment and what to change */}
                        {isRemodel && cd && (
                            <>
                                {(cd.remodel_images ?? []).length > 0 && (
                                    <div className="grid grid-cols-3 gap-2">
                                        {(cd.remodel_images ?? []).map((src, i) => (
                                            <a key={src} href={src} target="_blank" rel="noopener noreferrer" className="block aspect-square overflow-hidden rounded-lg border border-slate-100">
                                                <ProductImage src={src} alt={`${t('tailorComponents.remodelBadge')} ${i + 1}`} className="h-full w-full object-cover" loading="lazy" />
                                            </a>
                                        ))}
                                    </div>
                                )}
                                {cd.change_request && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.remodelChangeLabel')}
                                        </div>
                                        <p className="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{cd.change_request}</p>
                                    </div>
                                )}
                                {order.needed_by && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.remodelNeededBy')}
                                        </div>
                                        <p className="text-sm font-medium text-slate-900">{formatCalendarDay(order.needed_by, t)}</p>
                                    </div>
                                )}
                                {order.paid_remodel && <RemodelSteps order={order} onUpdated={onOrderUpdated} />}
                                {/* Only older remodels carry measurements; the form no longer asks. */}
                                {Object.keys(cd.measurements ?? {}).length > 0 && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.measurementsCm')}
                                        </div>
                                        <MeasurementList values={cd.measurements} />
                                    </div>
                                )}
                            </>
                        )}

                        {/* Custom design details */}
                        {isCustom && cd && (
                            <>
                                {cd.design_file_url?.match(/\.(jpg|jpeg|png|svg)$/i) && (
                                    <img
                                        src={cd.design_file_url}
                                        alt={t('tailorComponents.customDesignBadge')}
                                        className="w-full max-h-64 object-contain rounded-xl border border-slate-100 bg-slate-50"
                                        loading="lazy"
                                    />
                                )}
                                {readSpec(cd.customization).length > 0 && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <DesignSpecList
                                            spec={readSpec(cd.customization)}
                                            garment={readProductName(cd.customization)}
                                            label={t('tailorComponents.studioSpec')}
                                        />
                                    </div>
                                )}

                                <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                    <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
                                        {t('tailorComponents.garmentSpecs')}
                                    </div>
                                    <SpecRow label={t('tailorComponents.specType')}     value={(cd.garmentType ?? cd.garment_type ?? cd.clothingType) ?? undefined} />
                                    <SpecRow label={t('tailorComponents.specStyle')}    value={(cd.style ?? cd.subcategory) ?? undefined} />
                                    <SpecRow label={t('tailorComponents.specFabric')}   value={cd.fabric} />
                                    <SpecRow label={t('tailorComponents.specNeckline')} value={cd.components?.neckline ?? cd.neckline} />
                                    <SpecRow label={t('tailorComponents.specSleeves')}  value={cd.components?.sleeves  ?? cd.sleeves} />
                                    <SpecRow label={t('tailorComponents.specLength')}   value={cd.components?.length   ?? cd.length} />
                                </div>

                                <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                    <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
                                        {t('tailorComponents.colorsSection')}
                                    </div>
                                    <div className="flex gap-3 flex-wrap">
                                        {[
                                            { labelKey: 'tailorComponents.colorBase',   color: cd.baseColor },
                                            { labelKey: 'tailorComponents.colorAccent', color: cd.accentColor ?? cd.additionalColor },
                                            { labelKey: 'tailorComponents.colorLight',  color: cd.lighterShade },
                                            { labelKey: 'tailorComponents.colorDark',   color: cd.darkerShade },
                                        ].filter(c => c.color).map(c => (
                                            <div key={c.labelKey} className="flex flex-col items-center gap-1">
                                                <div className="w-10 h-10 rounded-xl border border-slate-200" style={{ backgroundColor: c.color }} />
                                                <span className="text-xs text-slate-400">{t(c.labelKey)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                    <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">
                                        {t('tailorComponents.sizeAndMeasurements')}
                                    </div>
                                    <SpecRow label={t('tailorComponents.specStandardSize')} value={cd.sizeStandard} />
                                    {Object.entries(cd.sizeCm ?? {}).map(([k, v]) => v
                                        ? <SpecRow key={k} label={t(measurementLabelKey(k), { defaultValue: k.charAt(0).toUpperCase() + k.slice(1) })} value={`${v} ${t('tailorComponents.cmUnit')}`} />
                                        : null
                                    )}
                                    <div className="pt-2">
                                        <MeasurementList
                                            values={cd.measurements}
                                            emptyText={cd.sizeStandard || Object.values(cd.sizeCm ?? {}).some(Boolean) ? undefined : t('measurements.noneProvided')}
                                        />
                                    </div>
                                    {(cd.height ?? cd.designElements?.height) && (
                                        <SpecRow label={t('tailorComponents.specHeight')} value={`${cd.height ?? cd.designElements?.height} ${t('tailorComponents.cmUnit')}`} />
                                    )}
                                </div>

                                {(cd.details ?? cd.designElements?.cuts ?? []).length > 0 && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.designDetailsSection')}
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {(cd.details ?? cd.designElements?.cuts ?? []).map(d => (
                                                <span key={d} className="text-xs bg-slate-200 text-slate-700 px-2.5 py-1 rounded-full">{d}</span>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {cd.customization_request && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.customizationRequest')}
                                        </div>
                                        <p className="text-sm text-slate-700 leading-relaxed">{cd.customization_request}</p>
                                    </div>
                                )}

                                {(cd.notes ?? cd.tailor_notes ?? cd.designElements?.customNotes) && (
                                    <div className="bg-slate-50 rounded-xl p-4 border border-slate-100">
                                        <div className="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">
                                            {t('tailorComponents.customNotesSection')}
                                        </div>
                                        <p className="text-sm text-slate-700 leading-relaxed">{cd.notes ?? cd.tailor_notes ?? cd.designElements?.customNotes}</p>
                                    </div>
                                )}
                            </>
                        )}

                        {order.measurements_purged && (
                            <p className="text-xs text-slate-400">{t('orderCare.measurementsDeleted')}</p>
                        )}

                        {/* Pricing */}
                        {order.total !== null && (
                            <div className="bg-slate-900 rounded-xl p-4 text-white">
                                <div className="space-y-1.5 text-sm">
                                    <div className="flex justify-between font-bold text-white">
                                        <span>{t('tailorComponents.total')}</span><span>₾{order.total}</span>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Action buttons */}
                        {onStatusChange && !isFinal && (
                            <div className="space-y-3 pt-1">
                                <p className="text-xs font-semibold text-slate-500 uppercase tracking-wide">
                                    {t('tailorComponents.orderActions')}
                                </p>
                                <div className="flex items-center gap-3 flex-wrap">
                                    {order.status === 'pending' && (awaitingPayment || awaitingGarment) && (
                                        <p className="w-full text-xs text-slate-500">{t(awaitingPayment ? 'tailorCare.startAfterFirstPayment' : 'tailorCare.startAfterArrival')}</p>
                                    )}

                                    {order.status === 'pending' && (
                                        <Button
                                            variant="default"
                                            size="sm"
                                            onClick={() => handleAction('processing')}
                                            disabled={!!actioning || awaitingPayment || awaitingGarment}
                                            className="flex items-center gap-2"
                                        >
                                            {actioning === 'processing'
                                                ? <><Loader2 className="w-3.5 h-3.5 animate-spin" /> {t('tailorComponents.accepting')}</>
                                                : t('tailorComponents.acceptOrder')
                                            }
                                        </Button>
                                    )}

                                    {order.status === 'processing' && order.paid_online && (
                                        <FinishWithPhotos busy={actioning === 'finished'} onFinish={(photos) => void handleAction('finished', photos)} />
                                    )}

                                    {order.status === 'processing' && !order.paid_online && (
                                        <Button
                                            variant="default"
                                            size="sm"
                                            onClick={() => handleAction('finished')}
                                            disabled={!!actioning}
                                            className="flex items-center gap-2"
                                        >
                                            {actioning === 'finished'
                                                ? <><Loader2 className="w-3.5 h-3.5 animate-spin" /> {t('tailorComponents.completing')}</>
                                                : t('tailorComponents.completeOrder')
                                            }
                                        </Button>
                                    )}

                                    {(order.status === 'pending' || order.status === 'processing') && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => handleAction('cancelled')}
                                            disabled={!!actioning}
                                            className="flex items-center gap-2 text-slate-600"
                                        >
                                            {actioning === 'cancelled'
                                                ? <><Loader2 className="w-3.5 h-3.5 animate-spin" /> {t('tailorComponents.cancelling')}</>
                                                : t('tailorComponents.cancelOrder')
                                            }
                                        </Button>
                                    )}

                                    <AnimatePresence>
                                        {actionErr && (
                                            <motion.div
                                                key="err"
                                                initial={{ opacity: 0, y: 6 }}
                                                animate={{ opacity: 1, y: 0 }}
                                                exit={{ opacity: 0 }}
                                                transition={{ duration: 0.3 }}
                                                className="flex items-center gap-1.5 text-xs font-medium text-slate-600"
                                            >
                                                <X className="w-3.5 h-3.5" />
                                                {t('tailorComponents.saveFailed')}
                                            </motion.div>
                                        )}
                                    </AnimatePresence>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {/* Messages tab — always mounted so polling keeps running */}
                <div className={activeTab === 'messages' ? 'block' : 'hidden'}>
                    <div className="p-6">
                        <OrderChat
                            orderId={order.id}
                            currentUserId={currentUserId}
                            isVisible={activeTab === 'messages'}
                            onUnreadCountChange={setUnreadCount}
                        />
                    </div>
                </div>
            </motion.div>
        </div>
    );
}

// ─── Main component ───────────────────────────────────────────────────────────

export function OrdersList({ orders, onStatusChange, onOrderUpdated }: OrdersListProps) {
    const { t, i18n } = useTranslation();
    const [viewing,  setViewing]  = useState<TailorOrder | null>(null);
    const [openTab,  setOpenTab]  = useState<'details' | 'messages'>('details');
    const [msgCounts, setMsgCounts] = useState<Record<number, number>>({});
    const currentUserId = getAuthUser()?.id ?? 0;
    const token = getAuthToken();

    useEffect(() => {
        if (!token) return;
        fetch('/api/messages/counts', {
            headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
        })
            .then(r => r.json())
            .then(d => setMsgCounts(d.counts ?? {}))
            .catch(() => {});
    }, [token]);

    const handleClose = () => {
        setViewing(null);
        setMsgCounts(c => ({ ...c }));
    };

    const hasUnread = (orderId: number) => countOthersMessages(orderId, msgCounts[orderId] ?? 0) > 0;

    return (
        <>
            <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100">
                    <h2 className="font-bold text-slate-900">{t('tailorComponents.ordersListTitle')}</h2>
                </div>

                {orders.length === 0 ? (
                    <div className="px-6 py-8 flex flex-col items-center text-center">
                        <p className="font-semibold text-slate-900 text-sm mb-1">{t('tailorComponents.noOrdersYet')}</p>
                    </div>
                ) : (
                    <>
                    {/* ── Mobile card list ── */}
                    <div className="sm:hidden divide-y divide-slate-100">
                        {orders.map((order, i) => {
                            const statusClasses = STATUS_CLASSES[order.status] ?? STATUS_CLASSES.pending;
                            const statusLabel   = t(STATUS_LABEL_KEYS[order.status] ?? STATUS_LABEL_KEYS.pending);
                            const productLabel = order.order_type === 'custom'
                                ? `${t('tailorComponents.customPrefix')}: ${order.custom_design_data?.garmentType ?? order.custom_design_data?.garment_type ?? order.custom_design_data?.clothingType ?? '—'}`
                                : (order.items[0]?.product_name ?? '—');
                            const dateLabel = order.created_at
                                ? new Date(order.created_at).toLocaleDateString(i18n.language === 'ka' ? 'ka-GE' : 'en-GB')
                                : '—';

                            return (
                                <motion.div
                                    key={order.id}
                                    initial={{ opacity: 0 }}
                                    animate={{ opacity: 1 }}
                                    transition={{ delay: i * 0.06 }}
                                    tabIndex={0}
                                    onClick={(event) => {
                                        if ((event.target as HTMLElement).closest('button, a, input, select, textarea')) return;
                                        setOpenTab('details'); setViewing(order);
                                    }}
                                    onKeyDown={(event) => {
                                        if (event.target !== event.currentTarget) return;
                                        if (event.key === 'Enter' || event.key === ' ') {
                                            event.preventDefault(); setOpenTab('details'); setViewing(order);
                                        }
                                    }}
                                    className="cursor-pointer p-4 hover:bg-slate-50 transition-colors focus-visible:outline focus-visible:outline-1"
                                >
                                    <div className="flex items-start justify-between gap-2 mb-2">
                                        <div>
                                            <span className="text-xs font-mono text-slate-400">{order.order_number}</span>
                                            <p className="font-semibold text-slate-900 text-sm mt-0.5">{order.customer.name}</p>
                                        </div>
                                        <span className={`inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full border flex-shrink-0 ${statusClasses}`}>
                                            {statusLabel}
                                        </span>
                                    </div>
                                    <p className="text-xs text-slate-500 truncate mb-3">{productLabel}</p>
                                    <div className="flex items-center justify-between">
                                        <div>
                                            {order.total !== null && <span className="text-sm font-bold text-slate-900">₾{order.total}</span>}
                                            <span className="text-xs text-slate-400 ml-2">{dateLabel}</span>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => { setOpenTab('details'); setViewing(order); }}
                                                className="text-xs"
                                            >
                                                {t('tailorComponents.viewBtn')}
                                            </Button>
                                            <button
                                                onClick={() => { setOpenTab('messages'); setViewing(order); }}
                                                className={`relative flex items-center gap-1.5 text-xs font-medium px-2.5 py-1.5 rounded-lg border transition-colors flex-shrink-0 ${
                                                    hasUnread(order.id)
                                                        ? 'bg-brand text-white border-brand'
                                                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'
                                                }`}
                                            >
                                                <MessageCircle className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </motion.div>
                            );
                        })}
                    </div>

                    {/* ── Desktop table ── */}
                    <div className="hidden sm:block overflow-x-auto">
                        <table className="w-full">
                            <thead>
                                <tr className="text-xs text-slate-500 uppercase tracking-wide border-b border-slate-100">
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold">{t('tailorComponents.orderCol')}</th>
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold table-cell">{t('tailorComponents.customerCol')}</th>
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold hidden md:table-cell">{t('tailorComponents.typeProductCol')}</th>
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold">{t('tailorComponents.statusCol')}</th>
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold">{t('tailorComponents.amountCol')}</th>
                                    <th className="text-left px-4 sm:px-6 py-3 font-semibold hidden lg:table-cell">{t('tailorComponents.dateCol')}</th>
                                    <th className="px-4 sm:px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody>
                                {orders.map((order, i) => {
                                    const statusClasses = STATUS_CLASSES[order.status] ?? STATUS_CLASSES.pending;
                                    const statusLabel   = t(STATUS_LABEL_KEYS[order.status] ?? STATUS_LABEL_KEYS.pending);
                                    const productLabel = order.order_type === 'custom'
                                        ? `${t('tailorComponents.customPrefix')}: ${order.custom_design_data?.garmentType ?? order.custom_design_data?.garment_type ?? order.custom_design_data?.clothingType ?? '—'}`
                                        : (order.items[0]?.product_name ?? '—');
                                    const dateLabel = order.created_at
                                        ? new Date(order.created_at).toLocaleDateString(i18n.language === 'ka' ? 'ka-GE' : 'en-GB')
                                        : '—';

                                    return (
                                        <motion.tr
                                            key={order.id}
                                            initial={{ opacity: 0 }}
                                            animate={{ opacity: 1 }}
                                            transition={{ delay: i * 0.06 }}
                                            tabIndex={0}
                                    onClick={(event) => {
                                        if ((event.target as HTMLElement).closest('button, a, input, select, textarea')) return;
                                        setOpenTab('details'); setViewing(order);
                                    }}
                                    onKeyDown={(event) => {
                                        if (event.target !== event.currentTarget) return;
                                        if (event.key === 'Enter' || event.key === ' ') {
                                            event.preventDefault(); setOpenTab('details'); setViewing(order);
                                        }
                                    }}
                                    className="cursor-pointer border-b border-slate-50 hover:bg-slate-50 transition-colors focus-visible:outline focus-visible:outline-1"
                                        >
                                            <td className="px-4 sm:px-6 py-4 text-sm font-mono text-slate-500">{order.order_number}</td>
                                            <td className="px-4 sm:px-6 py-4 text-sm font-medium text-slate-900 table-cell">{order.customer.name}</td>
                                            <td className="px-4 sm:px-6 py-4 text-sm text-slate-600 max-w-[180px] truncate hidden md:table-cell">{productLabel}</td>
                                            <td className="px-4 sm:px-6 py-4">
                                                <span className={`inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full border ${statusClasses}`}>
                                                    {statusLabel}
                                                </span>
                                            </td>
                                            <td className="px-4 sm:px-6 py-4 text-sm font-bold text-slate-900">{order.total !== null ? `₾${order.total}` : '—'}</td>
                                            <td className="px-4 sm:px-6 py-4 text-sm text-slate-500 hidden lg:table-cell">{dateLabel}</td>
                                            <td className="px-4 sm:px-6 py-4">
                                                <div className="flex items-center gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => { setOpenTab('details'); setViewing(order); }}
                                                        className="text-xs"
                                                    >
                                                        {t('tailorComponents.viewBtn')}
                                                    </Button>
                                                    <button
                                                        onClick={() => { setOpenTab('messages'); setViewing(order); }}
                                                        className={`relative flex items-center gap-1.5 text-xs font-medium px-2.5 py-1.5 rounded-lg border transition-colors flex-shrink-0 ${
                                                            hasUnread(order.id)
                                                                ? 'bg-brand text-white border-brand'
                                                                : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'
                                                        }`}
                                                    >
                                                        <MessageCircle className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </td>
                                        </motion.tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    </>
                )}
            </div>

            <AnimatePresence>
                {viewing && (
                    <OrderDetailModal
                        key={viewing.id}
                        order={viewing}
                        currentUserId={currentUserId}
                        initialTab={openTab}
                        onClose={handleClose}
                        onOrderUpdated={(updated) => {
                            onOrderUpdated?.(updated);
                            setViewing(updated);
                        }}
                        onStatusChange={onStatusChange
                            ? async (id, status, photos) => {
                                await onStatusChange(id, status, photos);
                                setViewing(v => v ? { ...v, status: status as TailorOrder['status'] } : null);
                              }
                            : undefined
                        }
                    />
                )}
            </AnimatePresence>
        </>
    );
}
