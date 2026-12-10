/**
 * Whether tailors pay monthly listing fees for their products
 * (App\Services\ListingFees, LISTING_FEES_ON). The page shell states it in a
 * meta tag, so the dashboard asks for nothing and shows nothing while they
 * are off. Without the tag they are off.
 */
export function listingFeesOn(): boolean {
    return document.querySelector<HTMLMetaElement>('meta[name="kere-listing-fees"]')?.content === 'on';
}
