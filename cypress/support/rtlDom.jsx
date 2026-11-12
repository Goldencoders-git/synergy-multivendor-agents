/**
 * Component-test support:
 *  - CrashBoundary: the exact TEST-ONLY React error boundary from the jest
 *    test-utils family (D-2 era) — catches a render-crash so a spec can
 *    ASSERT the defect instead of dying with it. D-2's crash contract
 *    must never degenerate into a silently-passing test, so the boundary
 *    is preserved on the Cypress side too.
 *  - countText/existsText: the RTL `screen.getAllByText(...).length`
 *    equivalent. Clears DOM text-node matching (`:contains`/cy.contains
 *    match ancestors too, which would break exact count contracts such
 *    as "فعال appears exactly in the two selling chips").
 */

import React from 'react';

export class CrashBoundary extends React.Component {
    constructor(props) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error) {
        return { error };
    }

    render() {
        if (this.state.error) {
            return <div data-testid="crash">{String(this.state.error.message || this.state.error)}</div>;
        }
        return this.props.children;
    }
}

/** RTL-normalized direct-text matcher: `text` (String) is compared EXACTLY
 *  against each element's normalized direct text content (RTL default);
 *  a RegExp is matched against it (RTL regex form SYNC helper). */
function countIn(doc, textOrRegex) {
    const matcher =
        typeof textOrRegex === 'string'
            ? (normalized) => normalized === textOrRegex
            : (normalized) => textOrRegex.test(normalized);
    let count = 0;
    doc.body.querySelectorAll('*').forEach((el) => {
        const direct = [...el.childNodes]
            .filter((n) => n.nodeType === 3)
            .map((n) => n.textContent)
            .join('')
            .replace(/\s+/g, ' ')
            .trim();
        if (matcher(direct)) {
            count += 1;
        }
    });
    return count;
}

/** RETRYING count assertion — the RTL waitFor/findBy semantics (the jest
 *  suite polled screen.getAllByText(...).length asynchronously). */
function countText(textOrRegex) {
    return cy.document({ log: false }).then((doc) => {
        return cy.wrap(null, { log: false, timeout: 10000 }).then(() => countIn(doc, textOrRegex));
    });
}

/** The count must be at least `min`, polled until it holds (jest
 *  expect(len).toBeGreaterThan / toBeGreaterThanOrEqual + waitFor). */
export function assertCountText(textOrRegex, min) {
    return cy.document({ log: false }).then((doc) => {
        return cy.wrap(null, { log: false, timeout: 10000 }).should(() => {
            expect(countIn(doc, textOrRegex), `countText(${String(textOrRegex)}) >= ${min}`).to.be.at.least(min);
        });
    });
}

/** The count must be EXACTLY `exact`, polled until it holds
 *  (jest toHaveLength + findBy equivalence). */
export function assertExactText(textOrRegex, exact) {
    return cy.document({ log: false }).then((doc) => {
        return cy.wrap(null, { log: false, timeout: 10000 }).should(() => {
            expect(countIn(doc, textOrRegex), `countText(${String(textOrRegex)}) === ${exact}`).to.equal(exact);
        });
    });
}
