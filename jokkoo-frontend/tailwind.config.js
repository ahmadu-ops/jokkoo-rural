/** @type {import('tailwindcss').Config} */
// Toutes les couleurs viennent des variables CSS de src/styles/tokens.css
export default {
  content: ['./index.html', './src/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        brand: { 900: 'var(--brand-900)', 800: 'var(--brand-800)', 700: 'var(--brand-700)', 500: 'var(--brand-500)', 100: 'var(--brand-100)', 50: 'var(--brand-50)' },
        ocre: { 500: 'var(--ocre-500)' },
        sable: { 50: 'var(--sable-50)', 100: 'var(--sable-100)', 200: 'var(--sable-200)' },
        ink: { 900: 'var(--ink-900)', 600: 'var(--ink-600)', 300: 'var(--ink-300)' },
        line: 'var(--line)',
      },
      borderRadius: { xl: '12px', lg: '10px' },
      boxShadow: { soft: '0 1px 2px rgba(20,59,41,.06), 0 2px 8px rgba(20,59,41,.04)' },
    },
  },
  plugins: [],
};
