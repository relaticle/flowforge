const WRITE_DELAY = 150;

// Session storage throws where the browser blocks it. The board then opens where it always did.
const read = (key) => {
    try {
        return { ...JSON.parse(window.sessionStorage.getItem(key)) };
    } catch {
        return {};
    }
};

const write = (key, positions) => {
    try {
        window.sessionStorage.setItem(key, JSON.stringify(positions));
    } catch {
        // A position that cannot be stored is not worth an error on the board.
    }
};

/**
 * Scrolls a board back to where this tab left it, then records every scroller as it moves.
 *
 * `scrollers` maps a kind to its selector. A scroller that carries a column id is remembered per column.
 * Returns the function that stops recording.
 */
export default function rememberPosition(root, name, scrollers) {
    const storageKey = `flowforge:position:${name}:${window.location.pathname}`;
    const positions = read(storageKey);
    let pendingWrite = null;

    const keyOf = (scroller) => {
        const kind = Object.keys(scrollers).find((kind) => scroller.matches(scrollers[kind]));

        return kind && [kind, scroller.dataset.columnId].filter((part) => part !== undefined).join(':');
    };

    const flush = () => {
        if (pendingWrite === null) {
            return;
        }

        clearTimeout(pendingWrite);
        pendingWrite = null;
        write(storageKey, positions);
    };

    const record = ({ target }) => {
        const key = keyOf(target);

        if (!key) {
            return;
        }

        // Read now and store later: a scroller that leaves the page before the write would report 0.
        positions[key] = { left: target.scrollLeft, top: target.scrollTop };
        pendingWrite ??= setTimeout(flush, WRITE_DELAY);
    };

    root.querySelectorAll(Object.values(scrollers).join(', ')).forEach((scroller) => {
        const { left, top } = positions[keyOf(scroller)] ?? {};

        if (left || top) {
            scroller.scrollTo({ left, top, behavior: 'instant' });
        }
    });

    // A scroll event does not bubble, so one capturing listener hears every scroller under the board.
    root.addEventListener('scroll', record, { capture: true, passive: true });
    window.addEventListener('pagehide', flush);

    return () => {
        root.removeEventListener('scroll', record, { capture: true });
        window.removeEventListener('pagehide', flush);
        flush();
    };
}
