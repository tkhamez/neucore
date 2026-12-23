import { Modal } from 'bootstrap';

/**
 * Opens a Bootstrap modal and restores focus to the trigger element when the modal is hidden.
 *
 * @param {string|Element} modalSelector CSS selector or DOM element of the modal
 * @returns {Modal} The Bootstrap Modal instance
 */
export function openModal(modalSelector) {
    const triggerElement = document.activeElement;
    const modalElement = typeof modalSelector === 'string'
        ? document.querySelector(modalSelector)
        : modalSelector;
    const modal = new Modal(modalElement);

    if (modalElement) {
        modalElement.addEventListener('hidden.bs.modal', () => {
            if (triggerElement?.isConnected && typeof triggerElement.focus === 'function') {
                triggerElement.focus();
            }
        }, { once: true });
    }

    modal.show();
    return modal;
}
