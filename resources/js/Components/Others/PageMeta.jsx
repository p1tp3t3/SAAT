import { Head } from '@inertiajs/react';
import { createContext, useCallback, useContext, useLayoutEffect, useState } from 'react';

/**
 * Pages don't wrap themselves in a layout: app.jsx gives every page its layout once (see Layouts/index.jsx),
 * and the layout stays mounted while you move between pages. A page describes itself with <PageMeta />,
 * which sets the browser title and hands the rest to the layout:
 *
 *   <PageMeta title="User Management" />
 *
 * Signed-in layout: heading (the bar title, defaults to title), subtitle, fullBleed (no padding).
 * Sign-in layout: heading, blurb, formTitle, formSubtitle.
 *
 * A page's <PageHeader title subtitle action /> also lands in the layout's title bar (see PageHeader), so the
 * title is shown once.
 */
const PageMetaContext = createContext(null);

/**
 * For layouts: [meta, setSlot, Provider]. Wrap the page in <Provider value={setSlot}> and read meta.
 * Four slots: 'page' (from <PageMeta />), 'header' (from <PageHeader />, which wins for heading/subtitle), 'back' (from
 * <BackButton />: the arrow at the end of the title bar) and 'filter' (from <ReportFilterBar />: the layout shows the filter bar under the title bar, and keeps it while you move
 * between the pages that have it).
 */
export function usePageMetaHost() {
    const [slots, setSlots] = useState({ page: {}, header: null, back: null, filter: null });
    const setSlot = useCallback((slot, value) => setSlots((current) => ({ ...current, [slot]: value })), []);

    const { page, header, back, filter } = slots;
    const meta = header ? { ...page, heading: header.title ?? page.heading, subtitle: header.subtitle ?? page.subtitle, action: header.action } : page;

    return [{ ...meta, back, filter }, setSlot, PageMetaContext.Provider];
}

/** For components that feed the layout: the slot setter, or null outside a layout. */
export function usePageMetaSlot() {
    return useContext(PageMetaContext);
}

export default function PageMeta({ title, ...meta }) {
    const setSlot = useContext(PageMetaContext);
    const key = JSON.stringify({ title, ...meta });

    // Before paint, so the bar never shows the previous page's title.
    useLayoutEffect(() => {
        setSlot?.('page', { title, ...meta });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key, setSlot]);

    return title ? <Head title={title} /> : null;
}
