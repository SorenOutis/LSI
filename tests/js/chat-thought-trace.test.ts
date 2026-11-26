import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ChatThoughtTrace from '@/components/ChatThoughtTrace.vue';
import {
    describeToolStep,
    extractResultPills,
    formatThinkingTimer
    
} from '@/lib/chatActivity';
import type {ChatActivityStep} from '@/lib/chatActivity';

describe('ChatThoughtTrace', () => {
    const sampleSteps: ChatActivityStep[] = [
        {
            id: 's1',
            icon: 'file-text',
            label: 'Reading the resume',
            status: 'completed',
        },
        {
            id: 's2',
            icon: 'users',
            label: '2 here now',
            status: 'completed',
            pills: [
                { dot: 'violet', code: 'PH', label: 'Plum Carabao', tag: 'you' },
                { dot: 'slate', code: 'PH', label: 'Slate Tuko' },
            ],
        },
        {
            id: 's3',
            icon: 'sparkles',
            label: 'Adding the finishing touches',
            status: 'completed',
        },
    ];

    it('renders active shimmer Thinking header with 0.1s tabular timer', () => {
        const wrapper = mount(ChatThoughtTrace, {
            props: {
                active: true,
                elapsedMs: 800,
                steps: [
                    {
                        id: 's1',
                        icon: 'file-text',
                        label: 'Reading the resume',
                        status: 'completed',
                    },
                    {
                        id: 's2',
                        icon: 'image',
                        label: 'Placing the photo',
                        status: 'running',
                    },
                ],
                open: true,
            },
        });

        const trigger = wrapper.get('[data-testid="chat-thought-trigger"]');
        expect(trigger.text()).toContain('Thinking');
        expect(trigger.text()).toContain('0.8s');
        expect(trigger.find('.echo-thinking-shimmer').exists()).toBe(true);
        expect(wrapper.find('.echo-step-active').text()).toContain('Placing the photo');
    });

    it('renders completed Thought for Xs header with vertical stems between steps only', () => {
        const wrapper = mount(ChatThoughtTrace, {
            props: {
                active: false,
                thinkingSeconds: 3,
                steps: sampleSteps,
                open: true,
            },
        });

        const trigger = wrapper.get('[data-testid="chat-thought-trigger"]');
        expect(trigger.text()).toContain('Thought for 3s');
        expect(trigger.find('.echo-thinking-shimmer').exists()).toBe(false);

        const rail = wrapper.get('[data-testid="chat-thought-rail"]');
        expect(rail.text()).toContain('Reading the resume');
        expect(rail.text()).toContain('2 here now');
        expect(rail.text()).toContain('PH');
        expect(rail.text()).toContain('Plum Carabao');
        expect(rail.text()).toContain('you');
        expect(rail.text()).toContain('Slate Tuko');
        expect(rail.text()).toContain('Adding the finishing touches');

        // 3 steps -> 2 vertical connector stems (omitted after the final step)
        const stems = rail.findAll('.w-px.flex-1');
        expect(stems).toHaveLength(2);
    });

    it('toggles rail visibility when trigger is clicked', async () => {
        const wrapper = mount(ChatThoughtTrace, {
            props: {
                active: false,
                thinkingSeconds: 2,
                steps: sampleSteps,
                open: true,
            },
        });

        const trigger = wrapper.get('[data-testid="chat-thought-trigger"]');
        await trigger.trigger('click');

        expect(wrapper.emitted('update:open')?.[0]).toEqual([false]);
    });
});

describe('chatActivity helpers', () => {
    it('formats active and completed timers accurately', () => {
        expect(formatThinkingTimer(800, true)).toBe('0.8s');
        expect(formatThinkingTimer(12400, true)).toBe('12s');
        expect(formatThinkingTimer(2600, false)).toBe('3s');
    });

    it('maps student and admin tools into warm human labels and pills', () => {
        const studentStep = describeToolStep('AssignmentsTool');
        expect(studentStep.icon).toBe('file-text');
        expect(studentStep.label).toBe('Checking your assignments');

        const researchStep = describeToolStep('research_topic', {
            topic: 'Photosynthesis',
        });
        expect(researchStep.icon).toBe('globe');
        expect(researchStep.pills[0]).toEqual({
            dot: 'slate',
            code: 'WIKI',
            label: 'Photosynthesis',
        });

        const studentPills = extractResultPills(
            'students',
            JSON.stringify({
                students: [
                    {
                        name: 'Angeline Cabrera',
                        sections: ['BSCS 3A'],
                        system_level: 5,
                    },
                ],
            }),
        );
        expect(studentPills).toEqual([
            {
                dot: 'violet',
                code: 'BSCS 3A',
                label: 'Angeline Cabrera',
                tag: 'Lv 5',
            },
        ]);
    });

    it('exposes matching tool-step presenters on window.EchoChat', () => {
        delete (window as unknown as { EchoChat?: unknown }).EchoChat;
        const js = readFileSync(
            join(process.cwd(), 'public/js/ai-chat-format.js'),
            'utf8',
        );
        new Function(js)();

        const echoChat = (
            window as unknown as {
                EchoChat: {
                    describeToolStep: (
                        name: string,
                        args?: unknown,
                    ) => { icon: string; label: string; badge: string | null };
                    extractResultPills: (
                        name: string,
                        result: string,
                    ) => Array<{ label: string }>;
                    formatElapsed: (ms: number, active: boolean) => string;
                };
            }
        ).EchoChat;

        const step = echoChat.describeToolStep('create_exam', {
            title: 'Midterm Quiz',
        });
        expect(step.icon).toBe('pen');
        expect(step.label).toBe('Preparing the exam draft');
        expect(step.badge).toBe('Needs review');

        expect(echoChat.formatElapsed(800, true)).toBe('0.8s');
        expect(echoChat.formatElapsed(3000, false)).toBe('3s');
    });
});
