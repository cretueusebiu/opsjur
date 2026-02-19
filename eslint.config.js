import antfu from '@antfu/eslint-config'

export default antfu({
    vue: true,
    typescript: true,
    ignores: [
        'resources/js/Components/ui/**',
        'resources/js/lib/**',
        'docs/**',
    ],
})
