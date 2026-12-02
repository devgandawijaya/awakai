/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./index.html",
    "./src/**/*.{js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      colors: {
        brand: {
          50: '#F0FDF4',
          100: '#DCFCE7',
          200: '#BBF7D0',
          300: '#86EFAC',
          400: '#4ADE80',
          500: '#22C55E',
          600: '#16A34A', // Primary Enterprise Green
          700: '#15803D',
          800: '#166534',
          900: '#14532D',
          950: '#052E16',
        },
        accent: {
          emerald: '#10B981',
          teal: '#0D9488',
          lime: '#65A30D',
        },
        navy: {
          700: '#334155',
          800: '#1E293B',
          900: '#0F172A', // High-contrast Ink
          950: '#020617',
        }
      },
    },
  },
  plugins: [],
}
