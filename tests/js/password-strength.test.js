// The strength bar under every new-password field. Advice only (the server
// rule is just 8 characters), but the advice should be right — and the bar
// must never go green: green means physical cash in GTrack.
import { describe, expect, it } from 'vitest';
import { MIN_LENGTH, passwordStrength } from '../../resources/js/password-strength.js';

describe('passwordStrength', () => {
    it('shows nothing for an empty field', () => {
        expect(passwordStrength('')).toEqual({ level: 0, tone: 'none', label: '', hint: '' });
        expect(passwordStrength(null).level).toBe(0);
    });

    it('counts down to the minimum length', () => {
        expect(MIN_LENGTH).toBe(8);
        expect(passwordStrength('abc')).toMatchObject({ level: 1, label: 'Too short', hint: '5 more characters to go' });
        expect(passwordStrength('abcdefg').hint).toBe('1 more character to go');
    });

    it('calls a long but plain password weak and says what to add', () => {
        expect(passwordStrength('abcdefgh')).toMatchObject({ level: 1, tone: 'red', label: 'Weak', hint: 'Mix upper and lower case.' });
    });

    it('marks down common words even when every box is ticked', () => {
        expect(passwordStrength('Password123!')).toMatchObject({
            label: 'Fair',
            hint: 'Avoid common words and runs like "password" or "12345".',
        });
        expect(passwordStrength('MyGcashShop99!').hint).toContain('common words');
    });

    it('marks down a repeated character', () => {
        expect(passwordStrength('aaaaBBBB1!')).toMatchObject({ label: 'Weak', hint: 'Avoid repeating the same character.' });
    });

    it('gives the next thing to improve on a good password', () => {
        expect(passwordStrength('Tindahan2026')).toMatchObject({ level: 3, tone: 'blue', label: 'Good', hint: 'Add a symbol like ! or @.' });
    });

    it('calls a long, mixed password strong with no hint', () => {
        expect(passwordStrength('Tindahan#Ko2026')).toEqual({ level: 4, tone: 'blue', label: 'Strong', hint: '' });
    });

    it('never uses green', () => {
        const samples = ['', 'a', 'abcdefgh', 'Password123!', 'Tindahan2026', 'Tindahan#Ko2026', 'x'.repeat(40)];
        for (const sample of samples) {
            expect(['none', 'red', 'amber', 'blue']).toContain(passwordStrength(sample).tone);
        }
    });
});
