/** Tailwind v3 config - compiled once into public/assets/css/tailwind.css (see package.json "build:css").
 *  Colours follow the app theme the admin picks (App\Helpers\AppTheme writes the palette as CSS variables
 *  in the layout): brand-* and orange-* are the theme's primary scale, accent-* its accent (the orange "+" / Buy Now). */
const v = (name) => `rgb(var(${name}) / <alpha-value>)`;
const brandScale = {
    50: v('--b-50'),
    100: v('--b-100'),
    200: v('--b-200'),
    300: v('--b-300'),
    400: v('--b-400'),
    500: v('--b-500'),
    600: v('--b-600'),
    700: v('--b-700'),
    800: v('--b-800'),
    900: v('--b-900'),
};

module.exports = {
    content: [
        './resources/views/**/*.blade.php',
        './public/assets/js/**/*.js',
        './app/**/*.php',
    ],
    theme: {
        extend: {
            colors: {
                brand: {
                    ...brandScale,
                    soft: v('--b-soft'),
                    gold: '#FFA000',
                    green: '#2E7D32',
                    cream: '#FFFFFF',
                },
                orange: brandScale,
                accent: {
                    50: v('--ac-50'),
                    100: v('--ac-100'),
                    500: v('--ac-500'),
                    600: v('--ac-600'),
                    DEFAULT: v('--ac-500'),
                },
                quick: { bg: v('--qb'), ink: v('--qi') },
                ink: { DEFAULT: '#121212', soft: '#4A4F55', muted: '#8A9096' },
                line: '#E8EDE9',
            },
            fontFamily: {
                sans: ['Nunito', 'sans-serif'],
                festive: ['Nunito', 'sans-serif'],
            },
            boxShadow: {
                festive: '0 5px 14px rgba(0, 0, 0, 0.07)',
                'card-hover': '0 10px 22px -8px rgb(var(--b-500) / 0.25)',
                card: '0 5px 14px rgba(0, 0, 0, 0.07)',
            },
        },
    },
};
