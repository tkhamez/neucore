/**
 * Test double for the "bootstrap" package.
 *
 * The real bundle has DOM side effects on import (data-api auto initialisation)
 * which unit/component tests neither need nor want. It is aliased globally in
 * vitest.config.js, so individual tests do not have to vi.mock("bootstrap").
 */

class NoOpComponent {
    show() {
        return this;
    }

    hide() {
        return this;
    }

    dispose() {
        return this;
    }
}

export const Collapse = NoOpComponent;
export const Dropdown = NoOpComponent;
export const Modal = NoOpComponent;
export const Tooltip = NoOpComponent;
