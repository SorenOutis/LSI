import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import HeroDemoWindow from '@/components/welcome/HeroDemoWindow.vue';

describe('HeroDemoWindow dynamic bot profiles', () => {
    it('renders updated bot name, role, and avatar image from botProfiles', () => {
        const wrapper = mount(HeroDemoWindow, {
            props: {
                prefersReducedMotion: true,
                botProfiles: {
                    chief: {
                        name: 'Holiday Chief',
                        role: 'Coordinates festive learning workflows.',
                        avatarUrl:
                            'https://example.test/storage/ai-bots/chief.png',
                    },
                },
            },
        });

        expect(wrapper.text()).toContain('Holiday Chief');
        expect(wrapper.text()).toContain(
            'Coordinates festive learning workflows.',
        );

        const avatarImg = wrapper.find(
            'img[src="https://example.test/storage/ai-bots/chief.png"]',
        );
        expect(avatarImg.exists()).toBe(true);
    });
});
