import { Loader2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { getAuthToken } from '../../hooks/useAuth';
import { formatTimestampDay } from '../../lib/dates';
import { listingFeesOn } from '../../lib/listingFees';
import { serverMessageKey } from '../../lib/serverMessage';
import { Button } from '../ui/button';

type ListingState = 'unpaid' | 'active' | 'due_soon' | 'lapsed';

interface ListedProduct {
    id: number;
    name: string;
    image: string | null;
    listed_until: string | null;
    state: ListingState;
}

type Fees =
    | { enabled: false }
    | { enabled: true; fee: number; renew_within_days: number; products: ListedProduct[] };

/** Shown while a product is off sale or about to be. */
const STATE_STYLE: Record<ListingState, string> = {
    unpaid: 'border-destructive/30 bg-destructive/10 text-destructive',
    lapsed: 'border-destructive/30 bg-destructive/10 text-destructive',
    due_soon: 'border-brand/30 bg-brand/5 text-brand',
    active: 'border-slate-200 bg-slate-50 text-slate-600',
};

/**
 * Monthly listing fees (App\Services\ListingFees): what each product owes and
 * one payment for everything due. Renders nothing, and asks the server
 * nothing, while fees are off, so the dashboard is unchanged until
 * LISTING_FEES_ON is switched on. `refreshKey` reloads it when the tailor adds
 * or removes a product.
 */
export function ListingFeesCard({ refreshKey }: { refreshKey: number }) {
    return listingFeesOn() ? <ListingFeesPanel refreshKey={refreshKey} /> : null;
}

function ListingFeesPanel({ refreshKey }: { refreshKey: number }) {
    const { t, i18n } = useTranslation();
    const [fees, setFees] = useState<Fees | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [paying, setPaying] = useState(false);
    const [payError, setPayError] = useState('');

    const load = useCallback(async () => {
        setLoadFailed(false);
        try {
            const res = await fetch('/api/tailor/listing-fees', {
                headers: { Authorization: `Bearer ${getAuthToken()}`, Accept: 'application/json' },
            });
            if (!res.ok) throw new Error(String(res.status));
            setFees(await res.json());
        } catch {
            setLoadFailed(true);
        }
    }, []);

    useEffect(() => { void load(); }, [load, refreshKey]);

    if (loadFailed) {
        return (
            <section className="border border-[#e5dfd8] bg-white p-5" role="alert">
                <p className="text-sm text-destructive">{t('listingFees.loadFailed')}</p>
                <Button variant="default" size="sm" className="mt-3" onClick={() => void load()}>{t('listingFees.retry')}</Button>
            </section>
        );
    }

    if (!fees || !fees.enabled || fees.products.length === 0) return null;

    const due = fees.products.filter((p) => p.state !== 'active');
    const amount = due.length * fees.fee;

    const pay = async () => {
        setPaying(true);
        setPayError('');
        try {
            const res = await fetch('/api/tailor/listing-fees/checkout', {
                method: 'POST',
                headers: { Authorization: `Bearer ${getAuthToken()}`, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ lang: i18n.language === 'en' ? 'en' : 'ka' }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.checkout_url) {
                setPayError(t(serverMessageKey(data.code) ?? 'listingFees.payFailed'));
                setPaying(false);
                return;
            }
            window.location.href = data.checkout_url;
        } catch {
            setPayError(t('listingFees.payFailed'));
            setPaying(false);
        }
    };

    const stateLabel = (p: ListedProduct) =>
        t(`listingFees.state_${p.state}`, { date: p.listed_until ? formatTimestampDay(p.listed_until, t) : '' });

    return (
        <section className="border border-[#e5dfd8] bg-white p-5" aria-labelledby="listing-fees-title">
            <h2 id="listing-fees-title" className="font-bold text-slate-900">{t('listingFees.title')}</h2>
            <p className="mt-1 text-sm text-slate-600">{t('listingFees.intro', { fee: fees.fee, days: fees.renew_within_days })}</p>

            <ul className="mt-4 divide-y divide-slate-100 border-y border-slate-100">
                {fees.products.map((p) => (
                    <li key={p.id} className="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <span className="min-w-0 break-words text-sm text-slate-900">{p.name}</span>
                        <span className={`inline-flex w-fit shrink-0 border px-2 py-1 text-xs font-medium ${STATE_STYLE[p.state]}`}>{stateLabel(p)}</span>
                    </li>
                ))}
            </ul>

            {due.length > 0 ? (
                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <p className="text-sm text-slate-700">{t('listingFees.dueTotal', { count: due.length, amount })}</p>
                    <Button variant="default" size="default" disabled={paying} onClick={() => void pay()}>
                        {paying ? <><Loader2 className="h-4 w-4 animate-spin" />{t('listingFees.paying')}</> : t('listingFees.payBtn', { amount })}
                    </Button>
                </div>
            ) : (
                <p className="mt-4 text-sm text-slate-500">{t('listingFees.nothingDue')}</p>
            )}
            {payError && <p role="alert" className="mt-2 text-sm text-destructive">{payError}</p>}
        </section>
    );
}
