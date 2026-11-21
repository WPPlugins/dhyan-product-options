/** @type {import('tailwindcss').Config} */
module.exports = {
	content: [
		'./src/admin/**/*.{js,jsx}',
		'./src/frontend/**/*.{js,jsx}',
		// PHP emits the admin wrapper classes (`wrap saue-admin`, `saue-admin-page`).
		// Without this, Tailwind cannot see `.saue-admin` and silently drops every
		// base rule scoped to it — including the admin's design-token block.
		'./includes/**/*.php',
	],
	theme: {
		extend: {
			colors: {
				primary: {
					DEFAULT: '#00A3A3',
					dark: '#008585',
					// Teal that clears 4.5:1 on white (measured 5.17:1). Use for any
					// teal TEXT or link; the lighter tokens above are for fills,
					// borders and indicators, where the bar is 3:1.
					text: '#007A7A',
					// Teal dark enough to carry WHITE text at 4.5:1 (measured
					// 6.79:1) — primary buttons, where #00A3A3 only reaches 3.10:1.
					strong: '#006666',
				},
				foreground: '#0F172A',
				// Secondary text sits on the wp-admin canvas (#F1F5F9), not on
				// white. #64748B measures 4.34:1 there; this measures 4.95:1.
				muted: '#5B6B82',
				surface: '#F8FAFC',
				'primary-soft': '#EFFAFB',
				border: {
					DEFAULT: '#E2E8F0',
					strong: '#CBD5E1',
				},
				// `success` / `warning` / `danger` are fill and indicator colours.
				// The `-text` variants are the darker ones that clear 4.5:1 on
				// white, for any text or link in that colour (measured 2026-10-06:
				// 5.48:1, 5.02:1 and 6.47:1 — the base colours are 2.54, 2.0 and 3.76).
				success: {
					DEFAULT: '#10B981',
					text: '#047857',
				},
				warning: {
					DEFAULT: '#F59E0B',
					text: '#B45309',
					// For text on a 10% amber tint, where #B45309 reaches only
					// 4.46:1; this measures 6.55:1.
					strong: '#92400E',
				},
				danger: {
					DEFAULT: '#EF4444',
					text: '#B91C1C',
				},
			},
			fontFamily: {
				sans: [ 'Inter', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif' ],
			},
			borderRadius: {
				card: '12px',
				control: '0.625rem',
			},
			boxShadow: {
				card: '0 1px 3px rgba(15, 23, 42, 0.06), 0 1px 2px rgba(15, 23, 42, 0.04)',
				'card-hover': '0 8px 24px -8px rgba(0, 163, 163, 0.18)',
			},
			maxWidth: {
				admin: '1120px',
			},
		},
	},
	corePlugins: {
		preflight: false,
	},
	plugins: [],
};
