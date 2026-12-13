// Stub for the `katex` package: the LaTeX feature is disabled, so the
// library is never called at runtime. Aliased in the build to keep the
// bundle (and its font assets) out of the vendored output.
export default {
  render() {},
  renderToString() {
    return '';
  },
};
