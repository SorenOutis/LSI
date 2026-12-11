import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import LessonIntroModal from '@/components/lesson/LessonIntroModal.vue';
import CertificatePreview from '@/components/study/CertificatePreview.vue';

const baseCertificate = {
    id: 1,
    certificate_code: 'LSI-2026-K7M4P9X2',
    verification_code: 'VRF-9X4B2N7Q',
    verify_url: '/certificates/verify/VRF-9X4B2N7Q',
    render_url: '/study/certificates/1/render',
    download_url: '/study/certificates/1/download',
    issued_at: '2026-12-07T00:00:00Z',
    issued_date_label: 'December 7, 2026',
    student_name: 'Ada Lovelace',
    course_id: 7,
    course_name: 'Computer Science Foundations',
    course_description: 'Core computer science principles.',
    total_lessons: 4,
    has_template: true,
    signatory_name: 'Dr. Maria Santos',
    signatory_title: 'Course Director',
    config: {
        name_x: 50,
        name_y: 48,
        name_color: '#FFFFFF',
        name_size: 'lg',
        show_date: true,
        date_x: 26,
        date_y: 82,
        signature_x: 74,
        signature_y: 82,
        show_code: true,
        code_size: 'lg',
        code_x: 66,
        code_y: 85,
        verify_x: 85,
        verify_y: 85,
    },
    learner_badge: {
        name: 'CS Foundations Graduate',
        description: 'Completed Computer Science Foundations.',
        image_url: '/storage/course-learner-badges/cs-badge.png',
    },
};

describe('Course certificates and learner badges UI', () => {
    it('renders the server-composited certificate image with protected preview, download link, and verify ID', () => {
        const wrapper = mount(CertificatePreview, {
            props: { certificate: baseCertificate },
        });

        expect(
            wrapper
                .find('[data-testid="certificate-rendered-preview"]')
                .exists(),
        ).toBe(true);
        const img = wrapper.find('img');
        expect(img.attributes('src')).toBe('/study/certificates/1/render');
        expect(img.attributes('draggable')).toBe('false');
        expect(
            wrapper
                .find('[data-testid="certificate-download-link"]')
                .attributes('href'),
        ).toBe('/study/certificates/1/download');
        expect(
            wrapper
                .find('[data-testid="certificate-verify-link"]')
                .attributes('href'),
        ).toBe('/certificates/verify/VRF-9X4B2N7Q');
        expect(wrapper.text()).toContain('LSI-2026-K7M4P9X2');
        expect(wrapper.text()).toContain('VRF-9X4B2N7Q');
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

        expect(indexSource).toContain(
            'data-testid="study-certificates-button"',
        );
        expect(indexSource).toContain('studyCertificates(');
        expect(indexSource).toContain('Course Certificate');
        expect(certPageSource).toContain('Certificates &amp; Learner Badges');
        expect(certPageSource).toContain('Course Learner Badges');
        expect(certPageSource).toContain('<CertificatePreview');
        expect(certPageSource).toContain(
            'data-testid="certificate-preview-dialog"',
        );
        expect(certPageSource).toContain('overflow-hidden');
        expect(certPageSource).not.toContain('overflow-y-auto');
        expect(certPageSource).not.toContain('template_image_url');
        expect(certPageSource).toContain('cert.render_url');
    });

    it('renders LessonIntroModal with objectives and emits continue when clicked', async () => {
        const wrapper = mount(LessonIntroModal, {
            props: {
                open: true,
                lessonTitle: 'Binary Numbers and Data Representation',
                lessonNumber: 1,
                totalLessons: 4,
                timeEstimate: '15 min',
                objectives: [
                    'Read binary place values.',
                    'Convert between binary and decimal.',
                ],
                hasDeck: true,
                completed: false,
            },
        });

        expect(wrapper.text()).toContain("What you'll learn");
        expect(wrapper.text()).toContain('Read binary place values.');
        expect(wrapper.text()).toContain('Start lesson');

        await wrapper
            .find('[data-testid="lesson-intro-continue"]')
            .trigger('click');
        expect(wrapper.emitted('continue')).toHaveLength(1);
    });
});
