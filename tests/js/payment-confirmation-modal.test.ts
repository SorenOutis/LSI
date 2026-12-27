import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import PaymentConfirmationModal from '@/components/courses/PaymentConfirmationModal.vue';

describe('PaymentConfirmationModal', () => {
    it('opens the native dialog on initial mount when open is true and emits close on continue', async () => {
        const originalShowModal = HTMLDialogElement.prototype.showModal;
        const originalClose = HTMLDialogElement.prototype.close;

        const showModalSpy = vi.fn(function (this: HTMLDialogElement) {
            this.setAttribute('open', '');
        });
        const closeSpy = vi.fn(function (this: HTMLDialogElement) {
            this.removeAttribute('open');
        });

        HTMLDialogElement.prototype.showModal = showModalSpy;
        HTMLDialogElement.prototype.close = closeSpy;

        try {
            const wrapper = mount(PaymentConfirmationModal, {
                props: {
                    open: true,
                    confirmation: {
                        status: 'succeeded',
                        badgeLabel: 'CERTIFICATE RELEASED',
                        title: 'Congratulations! Certificate Released',
                        planLabel: 'Verified Certificate · One-time',
                        accessLabel: 'Clean PNG Download & QR Verification',
                        reference: 'pi_test_123',
                        amountLabel: '₱199',
                        paidAt: '2026-12-25T09:48:29.000Z',
                        provider: 'Stripe',
                        courseName: 'SQL & Relational Database Engineering',
                        message:
                            'Your verified certificate for SQL & Relational Database Engineering is now released and ready to download.',
                    },
                },
            });

            await nextTick();
            await nextTick();

            expect(showModalSpy).toHaveBeenCalledTimes(1);
            const proBadge = wrapper.find(
                '[data-testid="payment-confirmation-pro-badge"]',
            );
            expect(proBadge.exists()).toBe(true);
            expect(proBadge.find('clipPath').exists()).toBe(true);
            expect(proBadge.find('.payment-pro-sheen').exists()).toBe(true);
            expect(wrapper.text()).toContain('CERTIFICATE RELEASED');
            expect(wrapper.text()).toContain(
                'Congratulations! Certificate Released',
            );
            expect(wrapper.text()).toContain('₱199');
            expect(wrapper.text()).toContain('pi_test_123');

            await wrapper
                .find('[data-testid="payment-confirmation-continue"]')
                .trigger('click');

            expect(wrapper.text()).toContain('View Certificate');
            expect(wrapper.emitted('close')).toHaveLength(1);
        } finally {
            HTMLDialogElement.prototype.showModal = originalShowModal;
            HTMLDialogElement.prototype.close = originalClose;
        }
    });

    it('shows Start Learning CTA instead of View Certificate for LSI Pro receipts', async () => {
        const originalShowModal = HTMLDialogElement.prototype.showModal;
        const originalClose = HTMLDialogElement.prototype.close;

        HTMLDialogElement.prototype.showModal = vi.fn(function (
            this: HTMLDialogElement,
        ) {
            this.setAttribute('open', '');
        });
        HTMLDialogElement.prototype.close = vi.fn(function (
            this: HTMLDialogElement,
        ) {
            this.removeAttribute('open');
        });

        try {
            const wrapper = mount(PaymentConfirmationModal, {
                props: {
                    open: true,
                    confirmation: {
                        status: 'succeeded',
                        badgeLabel: 'LSI PRO UNLOCKED',
                        title: 'Payment Receipt',
                        planLabel: 'LSI Pro · Lifetime',
                        accessLabel: 'All Modules & Certificates',
                        reference: 'pi_pro_123',
                        amountLabel: '₱499',
                        paidAt: '2026-12-27T12:25:00.000Z',
                        provider: 'Stripe',
                        message: 'Verified official payment receipt.',
                    },
                },
            });

            await nextTick();
            await nextTick();

            const cta = wrapper.find(
                '[data-testid="payment-confirmation-continue"]',
            );
            expect(cta.text()).toBe('Start Learning');
            expect(cta.text()).not.toContain('View Certificate');
        } finally {
            HTMLDialogElement.prototype.showModal = originalShowModal;
            HTMLDialogElement.prototype.close = originalClose;
        }
    });
});
