import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CertificatePreview from '@/components/study/CertificatePreview.vue';

const baseCertificate = {
    id: 1,
    certificate_code: 'LSI-2026-ABC123',
    issued_at: '2026-12-07T00:00:00Z',
    issued_date_label: 'December 7, 2026',
    student_name: 'Ada Lovelace',
    course_id: 7,
    course_name: 'Computer Science Foundations',
    course_description: 'Core computer science principles.',
    total_lessons: 4,
    template_image_url: '/storage/course-certificates/cs-template.png',
    config: {
        name_x: 50,
        name_y: 48,
        name_color: '#0f172a',
        name_size: 'lg',
        show_date: true,
        date_y: 68,
        show_code: true,
    },
    learner_badge: {
        name: 'CS Foundations Graduate',
        description: 'Completed Computer Science Foundations.',
        image_url: '/storage/course-learner-badges/cs-badge.png',
    },
};

describe('Course certificates and learner badges UI', () => {
    it('overlays the student account name onto the uploaded certificate template image', () => {
        const wrapper = mount(CertificatePreview, {
            props: { certificate: baseCertificate },
        });

        expect(
            wrapper.find('[data-testid="certificate-template-preview"]').exists(),
        ).toBe(true);
        expect(wrapper.find('img').attributes('src')).toBe(
            '/storage/course-certificates/cs-template.png',
        );
        const nameEl = wrapper.find('[data-testid="certificate-student-name"]');
        expect(nameEl.text()).toBe('Ada Lovelace');
        expect(nameEl.attributes('style')).toContain('top: 48%');
        expect(wrapper.text()).toContain('December 7, 2026');
        expect(wrapper.text()).toContain('LSI-2026-ABC123');
    });

    it('renders the built-in formal certificate fallback when no template image is uploaded', () => {
        const wrapper = mount(CertificatePreview, {
            props: {
                certificate: {
                    ...baseCertificate,
                    template_image_url: null,
                },
            },
        });

        expect(
            wrapper.find('[data-testid="certificate-fallback-preview"]').exists(),
        ).toBe(true);
        expect(wrapper.text()).toContain('Ada Lovelace');
        expect(wrapper.text()).toContain('Computer Science Foundations');
    });

    it('wires the Certificates button on Study/Index and renders Certificates & Learner Badges on Study/Certificates', () => {
        const indexSource = readFileSync(
            join(process.cwd(), 'resources/js/pages/Study/Index.vue'),
            'utf8',
        );
        const certPageSource = readFileSync(
            join(process.cwd(), 'resources/js/pages/Study/Certificates.vue'),
            'utf8',
        );

        expect(indexSource).toContain('data-testid="study-certificates-button"');
        expect(indexSource).toContain('studyCertificates(');
        expect(indexSource).toContain('Course Certificate');
        expect(certPageSource).toContain('Certificates &amp; Learner Badges');
        expect(certPageSource).toContain('Course Learner Badges');
        expect(certPageSource).toContain('<CertificatePreview');
    });
});
