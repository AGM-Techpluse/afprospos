import { CSSProperties, ReactNode, useCallback, useEffect, useRef, useState } from 'react';

interface AdminDetailRowProps {
    label: string;
    value: ReactNode;
}

/**
 * A single key-value row for detail/info cards (UI/UX §6.1).
 *
 * Layout: [fixed 130px label] | [vertical divider] | [value, left-aligned]
 *
 * - Label column is capped at 130px. At rest, overflowing labels truncate
 *   with an ellipsis; on hover, the full untruncated text scrolls cleanly by
 *   its exact overflow width so the hidden end of the label is readable.
 * - A 1px vertical divider separates the label from the value.
 * - Value is left-aligned and grows to fill the remaining space.
 * - Rows are separated by a horizontal bottom border (last row excluded).
 */
export default function AdminDetailRow({ label, value }: AdminDetailRowProps) {
    const containerRef = useRef<HTMLDivElement>(null);
    const labelRef = useRef<HTMLSpanElement>(null);
    const [overflowPx, setOverflowPx] = useState(0);

    const measure = useCallback(() => {
        const container = containerRef.current;
        const el = labelRef.current;
        if (!container || !el) return;
        const delta = Math.max(0, Math.ceil(el.scrollWidth - container.clientWidth));
        setOverflowPx(delta);
    }, []);

    useEffect(() => {
        measure();
    }, [label, measure]);

    const hasOverflow = overflowPx > 0;
    const marqueeStyle = hasOverflow
        ? ({ '--marquee-offset': `-${overflowPx}px` } as CSSProperties)
        : undefined;

    return (
        <div className="flex items-center py-2.5 border-b border-admin-border last:border-b-0">
            {/* Label column — fixed 130px, marquee on hover when text overflows */}
            <div ref={containerRef} className="detail-label-container shrink-0 w-[130px] overflow-hidden" onMouseEnter={measure}>
                <span
                    ref={labelRef}
                    style={marqueeStyle}
                    className={`block text-sm text-admin-text2 whitespace-nowrap truncate ${
                        hasOverflow ? 'detail-label-marquee--overflow' : ''
                    }`}
                    title={label}
                >
                    {label}
                </span>
            </div>

            {/* Vertical divider */}
            <div className="shrink-0 w-px self-stretch bg-admin-border mx-3" aria-hidden="true" />

            {/* Value — left-aligned, fills remaining space */}
            <div className="flex-1 min-w-0 text-sm font-medium text-admin-text">
                {value}
            </div>
        </div>
    );
}
