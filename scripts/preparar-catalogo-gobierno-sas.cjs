// Genera el catálogo candidato de la versión de SAS que se auditó.
// node preparar-catalogo-gobierno-sas.cjs APP_SAS.js SALIDA.json [ESTADO_NAVEGADOR.json]
const fs = require("node:fs");
const vm = require("node:vm");
const { transformSync } = require("esbuild");

const [input, output, browserFile] = process.argv.slice(2);
if (!input || !output) {
  console.error("Uso: node preparar-catalogo-gobierno-sas.cjs APP_SAS.js SALIDA.json [ESTADO_NAVEGADOR.json]");
  process.exit(1);
}

const source = fs.readFileSync(input, "utf8");
const code = transformSync(source, { loader: "js", legalComments: "none" }).code;
const start = code.search(/\bp\s*=\s*\[\{\s*id:/);
const end = code.indexOf("function k(e2)", start);
const routes = code.match(/\b_e\s*=\s*\[(.+?)\],\s*ve\s*=/s)?.[1];
const docs = code.match(/\bwe\s*=\s*\[(.+?)\];\s*function Te\(/s)?.[1];
if (start < 0 || end <= start || !routes || !docs
  || !source.includes("suministro-control:supply-orders:v1")) {
  throw new Error("El archivo no coincide con la versión de Contratos de Gobierno de SAS que se revisó.");
}

const script = `var ${code.slice(start, end)}
({
  contracts: b, contractItems: S, suppliers: p, institutions: h, units: v, users: y,
  transportRoutes: [${routes}], documents: [${docs}],
  baseSupplyOrders: ee, baseSupplyRequests: T, baseRemissions: D,
  baseInvoices: te, baseInventoryMovements: O, baseAudit: re
})`;
const snapshot = vm.runInNewContext(script, { d: new Proxy({}, { get: () => null }) }, { timeout: 1500 });
const dynamic = {
  createdSupplyOrders: [], createdSupplyRequests: [], createdSupplyOrderDetails: {},
  remissionedSupplyOrderIds: [], generatedSupplyRemissionFolios: {}, approvedSupplyRemissionOrderIds: [],
  supplyOrderDeliveryStatusOverrides: {}, supplyBillingDrafts: {}, completedSupplyBillingOrderIds: [],
  generatedPaymentLetters: {},
};
if (browserFile) {
  const file = JSON.parse(fs.readFileSync(browserFile, "utf8").replace(/^\uFEFF/, ""));
  const data = file?.data ?? file;
  if (!data || typeof data !== "object" || Array.isArray(data)
    || Object.keys(data).some((key) => !(key in dynamic))) {
    throw new Error("El archivo de navegador no tiene el formato esperado de SAS.");
  }
  for (const [key, value] of Object.entries(data)) {
    if (!value || typeof value !== "object" || Array.isArray(value) !== Array.isArray(dynamic[key])) {
      throw new Error(`La sección ${key} no tiene el formato esperado.`);
    }
    dynamic[key] = value;
  }
}

const privateKeys = new Set(["password", "confirmpassword", "plainpassword", "remembertoken",
  "sessiontoken", "accesstoken", "secret", "privatekey", "proto", "prototype", "constructor"]);
const data = { ...snapshot, ...dynamic };
const json = JSON.stringify({
  origen: browserFile ? "catálogo precargado y estado del navegador de SAS" : "catálogo precargado del proyecto de SAS",
  data,
}, (key, value) => privateKeys.has(key.replace(/[^a-z0-9]/gi, "").toLowerCase()) ? undefined : value, 2);
fs.writeFileSync(output, json + "\n", { flag: "wx" });
console.log(Object.fromEntries(Object.entries(data).filter(([, rows]) => Array.isArray(rows))
  .map(([name, rows]) => [name, rows.length])));
