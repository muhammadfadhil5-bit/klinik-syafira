function tentukanTingkat() {
  const nav = navigator;
  if (nav.connection?.saveData) return "2d";
  if (matchMedia("(prefers-reduced-motion: reduce)").matches) return "2d";
  const uji = document.createElement("canvas");
  if (!(uji.getContext("webgl2") ?? uji.getContext("webgl"))) return "2d";
  const memori = nav.deviceMemory ?? 4;
  const inti = navigator.hardwareConcurrency ?? 4;
  if (memori <= 2 || inti <= 2) return "2d";
  const hp = matchMedia("(pointer: coarse)").matches || innerWidth < 768;
  return hp || memori < 8 ? "ringan" : "penuh";
}
export {
  tentukanTingkat
};
