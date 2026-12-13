import * as esbuild from 'esbuild';

await esbuild.build({
  entryPoints: ['entry.js'],
  bundle: true,
  minify: true,
  format: 'iife',
  globalName: 'HerbieMilkdownBundle',
  define: {
    'process.env.NODE_ENV': '"production"',
  },
  alias: {
    'katex/dist/katex.min.css': './empty.css',
    katex: './katex-stub.js',
  },
  loader: {
    '.woff': 'file',
    '.woff2': 'file',
    '.ttf': 'file',
    '.eot': 'file',
    '.otf': 'file',
    '.png': 'file',
    '.gif': 'file',
  },
  outfile: '../../assets/vendor/milkdown/milkdown.min.js',
});
