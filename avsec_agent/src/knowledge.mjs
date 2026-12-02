// avsec_agent/src/knowledge.mjs
// Basis pengetahuan Dangerous Goods (IATA DGR / ICAO Technical Instructions / ICAO Annex 17)
// Dipakai oleh node "think" sebagai aturan deterministik (dapat diaudit) sebelum/bersama LLM.

export const DG_RULES = [
  {
    id: 'LITHIUM_ION',
    label: 'Baterai Lithium-Ion',
    un: 'UN3480 / UN3481',
    dgClass: '9',
    severity: 0.9,
    regulation: 'IATA DGR Sec. II/IA & PI 965-967 · ICAO TI Part 2 Ch.9 · ICAO Annex 17 §4.5',
    keywords: ['lithium', 'li-ion', 'li ion', 'lipo', 'baterai', 'battery', 'batteries', 'power bank', 'powerbank', 'sel baterai', 'aki litium', 'vape', 'rokok elektrik', 'e-cigarette'],
    xraySignature: 'ARRAY_OF_DENSE_CELLS',
  },
  {
    id: 'LITHIUM_METAL',
    label: 'Baterai Lithium Metal',
    un: 'UN3090 / UN3091',
    dgClass: '9',
    severity: 0.9,
    regulation: 'IATA DGR PI 968-970 · ICAO TI Part 2 Ch.9',
    keywords: ['lithium metal', 'baterai koin', 'coin cell', 'cr2032'],
    xraySignature: 'ARRAY_OF_DENSE_CELLS',
  },
  {
    id: 'AEROSOL',
    label: 'Aerosol / Semprotan Bertekanan',
    un: 'UN1950',
    dgClass: '2.1 / 2.2',
    severity: 0.8,
    regulation: 'IATA DGR PI 203 · ICAO TI Part 3 Ch.1',
    keywords: ['aerosol', 'semprotan', 'spray', 'pengharum', 'deodoran', 'hairspray', 'cat semprot', 'pylox', 'pilox'],
    xraySignature: 'PRESSURIZED_CYLINDER',
  },
  {
    id: 'COMPRESSED_GAS',
    label: 'Gas Bertekanan / Tabung',
    un: 'UN1002 / UN1956 / UN1075',
    dgClass: '2.1 / 2.2',
    severity: 0.9,
    regulation: 'IATA DGR PI 200 · ICAO TI Part 4 Ch.1',
    keywords: ['tabung', 'gas', 'lpg', 'oksigen', 'oxygen', 'nitrogen', 'cylinder', 'bertekanan', 'pressurized', 'acetylene', 'asetilen', 'apar', 'pemadam', 'butana', 'butane', 'propana', 'propane', 'korek api', 'lighter'],
    xraySignature: 'PRESSURIZED_CYLINDER',
  },
  {
    id: 'FLAMMABLE_LIQUID',
    label: 'Cairan Mudah Terbakar',
    un: 'UN1993 / UN1266 / UN1263',
    dgClass: '3',
    severity: 0.85,
    regulation: 'IATA DGR PI 364-365 · ICAO TI Part 3 Ch.1',
    keywords: ['bensin', 'thinner', 'tiner', 'spiritus', 'terpentin', 'aseton', 'acetone', 'pelarut', 'solvent', 'alkohol', 'etanol', 'ethanol', 'metanol', 'parfum', 'perfume', 'cat', 'pernis', 'varnish', 'adhesive', 'flammable', 'mudah terbakar'],
    xraySignature: 'LIQUID_CONTAINER_DENSE',
  },
  {
    id: 'EXPLOSIVE',
    label: 'Bahan Peledak / Kembang Api',
    un: 'UN0336 / UN0431 / UN0030',
    dgClass: '1',
    severity: 1.0,
    regulation: 'ICAO TI Part 3 Ch.1 (Class 1) · ICAO Annex 17 §4.5 · UU No.1/2009 Penerbangan',
    keywords: ['petasan', 'mercon', 'kembang api', 'mesiu', 'detonator', 'dinamit', 'explosive', 'peledak', 'amunisi', 'ammunition', 'flare'],
    xraySignature: 'DENSE_ORGANIC_MASS_WITH_WIRING',
  },
  {
    id: 'CORROSIVE',
    label: 'Zat Korosif',
    un: 'UN1789 / UN2794 / UN1760',
    dgClass: '8',
    severity: 0.75,
    regulation: 'IATA DGR PI 855-856 · ICAO TI Part 3 Ch.1',
    keywords: ['asam', 'acid', 'aki basah', 'accu', 'korosif', 'corrosive', 'soda api', 'kaustik', 'hcl', 'air raksa', 'merkuri', 'mercury'],
    xraySignature: 'LIQUID_CONTAINER_DENSE',
  },
  {
    id: 'OXIDIZER',
    label: 'Oksidator / Peroksida Organik',
    un: 'UN1479 / UN3149',
    dgClass: '5.1 / 5.2',
    severity: 0.8,
    regulation: 'IATA DGR PI 559-570 · ICAO TI Part 3 Ch.1',
    keywords: ['peroksida', 'peroxide', 'kaporit', 'oksidator', 'oxidizer', 'klorin', 'chlorine', 'nitrat', 'nitrate'],
    xraySignature: 'DENSE_ORGANIC_MASS_WITH_WIRING',
  },
  {
    id: 'TOXIC_INFECTIOUS',
    label: 'Zat Beracun / Infeksius',
    un: 'UN2814 / UN3373 / UN2902',
    dgClass: '6.1 / 6.2',
    severity: 0.8,
    regulation: 'IATA DGR PI 650 · ICAO TI Part 3 Ch.1',
    keywords: ['pestisida', 'pesticide', 'herbisida', 'insektisida', 'racun', 'poison', 'beracun', 'toxic', 'infeksius', 'infectious', 'spesimen', 'specimen biologis', 'biohazard'],
    xraySignature: 'LIQUID_CONTAINER_DENSE',
  },
  {
    id: 'RADIOACTIVE',
    label: 'Bahan Radioaktif',
    un: 'UN2910 / UN2915',
    dgClass: '7',
    severity: 1.0,
    regulation: 'IATA DGR PI 951-974 · ICAO TI Part 3 Ch.1 · BAPETEN',
    keywords: ['radioaktif', 'radioactive', 'isotop', 'isotope', 'uranium', 'sumber radiasi'],
    xraySignature: 'SHIELDED_HIGH_Z_BLOCK',
  },
  {
    id: 'MAGNETIZED_OR_DRY_ICE',
    label: 'Material Magnetik / Es Kering',
    un: 'UN2807 / UN1845',
    dgClass: '9',
    severity: 0.6,
    regulation: 'IATA DGR PI 953 / PI 954',
    keywords: ['magnet', 'magnetik', 'magnetized', 'es kering', 'dry ice', 'karbon dioksida padat'],
    xraySignature: 'DENSE_METALLIC_MASS',
  },
];

// Komoditas yang secara umum dianggap bukan Dangerous Goods (untuk deteksi ketidaksesuaian deklarasi vs hasil scan)
export const BENIGN_HINTS = [
  'garmen', 'tekstil', 'pakaian', 'baju', 'kaos', 'kain', 'katun', 'sepatu', 'tas', 'buku', 'kertas', 'makanan', 'buah', 'sayur',
  'ikan', 'seafood', 'kopi', 'teh', 'furnitur', 'mebel', 'kerajinan', 'handicraft', 'mainan', 'boneka', 'general',
  'vaksin', 'obat', 'medis', 'farmasi', 'pharma', 'suku cadang', 'spare part', 'sparepart', 'komponen', 'panel',
];

export const BENIGN_LIGHT_HINTS = [
  'garmen', 'tekstil', 'pakaian', 'baju', 'kaos', 'kain', 'katun', 'kapas', 'busa', 'spons', 'kertas', 'karton',
  'makanan', 'buah', 'sayur', 'kopi', 'teh', 'kerupuk', 'roti', 'snack', 'mainan', 'boneka', 'sepatu', 'tas', 'insulasi',
];

export const POOR_DATA_PLACEHOLDERS = [
  'barang', 'paket', 'dos', 'dus', 'kargo', 'cargo', 'item', 'lain', 'lain-lain', 'lainnya', 'misc',
  'sample', 'tes', 'test', 'testing', 'coba', 'dummy', 'asdf', 'qwer', 'xxx', 'zzz', 'abc', '123',
  'general', 'none', 'n/a', 'na', 'unknown', '-',
];

/**
 * Evaluasi kualitas data input manifes & anomali fisik (berat, volume, kepadatan, dan komoditas).
 */
export function evaluateManifestDataQuality(cargo = {}) {
  const desc = String(cargo.description || '').trim();
  const descLower = desc.toLowerCase();
  const normDesc = descLower.replace(/[^a-z0-9]/g, '');
  const shipper = String(cargo.shipper || '').trim();
  const consignee = String(cargo.consignee || '').trim();
  const commType = String(cargo.commodity_type || 'GENERAL_CARGO').toUpperCase();
  const qty = Number(cargo.quantity ?? 1);
  const weightKg = Number(cargo.declared_weight_kg ?? 0);
  const volRaw = cargo.volume_cbm;
  const volCbm = (volRaw !== null && volRaw !== undefined && Number(volRaw) > 0) ? Number(volRaw) : null;
  const densityKgM3 = (volCbm && weightKg > 0) ? Math.round((weightKg / volCbm) * 10) / 10 : null;
  const avgPieceKg = (qty > 0 && weightKg > 0) ? Math.round((weightKg / qty) * 100) / 100 : null;

  const issues = [];
  const hasRepeats = /(.)\1{3,}/i.test(normDesc);
  const onlyDigitsOrPunct = !/[a-z]/i.test(desc);
  const isPlaceholder = POOR_DATA_PLACEHOLDERS.includes(descLower) || POOR_DATA_PLACEHOLDERS.includes(normDesc);

  if (!desc || desc.length < 5 || normDesc.length < 4 || hasRepeats || onlyDigitsOrPunct || isPlaceholder) {
    issues.push({
      code: 'POOR_MANIFEST_DESCRIPTION',
      label: 'Deskripsi Manifes Tidak Valid / Terlalu Samar',
      severity: 0.78,
      mismatch: true,
      xraySignature: 'ARRAY_OF_DENSE_CELLS',
      regulation: 'IATA e-AWB Resolution 600a · ICAO Annex 17 §4.5 (Clear Cargo Description)',
      detail: `Deskripsi barang "${desc || '-'}" terlalu singkat, generik, atau tidak spesifik sehingga berisiko menyamarkan isi kargo berbahaya.`,
    });
  }

  if ((shipper && (shipper.length < 3 || /^\d+$/.test(shipper) || POOR_DATA_PLACEHOLDERS.includes(shipper.toLowerCase())))
      || (consignee && (consignee.length < 3 || /^\d+$/.test(consignee) || POOR_DATA_PLACEHOLDERS.includes(consignee.toLowerCase())))) {
    issues.push({
      code: 'INVALID_PARTY_DATA',
      label: 'Data Shipper / Consignee Tidak Lengkap atau Mencurigakan',
      severity: 0.65,
      mismatch: true,
      xraySignature: 'PRESSURIZED_CYLINDER',
      regulation: 'ICAO Annex 17 §4.5 (Known Consignor / Account Consignor Verification)',
      detail: `Identitas pengirim ("${shipper || '-'}") atau penerima ("${consignee || '-'}") tidak memenuhi format standar entitas logistik.`,
    });
  }

  if (weightKg <= 0 || qty <= 0) {
    issues.push({
      code: 'INVALID_WEIGHT_OR_QTY',
      label: 'Data Berat atau Jumlah Koli Tidak Valid',
      severity: 0.75,
      mismatch: true,
      xraySignature: 'ARRAY_OF_DENSE_CELLS',
      regulation: 'IATA CSC Resolution 600b (Manifest Weight Accuracy)',
      detail: `Berat deklarasi (${weightKg} kg) atau jumlah koli (${qty}) bernilai tidak valid.`,
    });
  } else if (avgPieceKg !== null && avgPieceKg < 0.15 && qty >= 10) {
    issues.push({
      code: 'ABNORMAL_PIECE_WEIGHT_RATIO',
      label: 'Rasio Berat per Koli Tidak Wajar',
      severity: 0.68,
      mismatch: true,
      xraySignature: 'ARRAY_OF_DENSE_CELLS',
      regulation: 'IATA Cargo Handling Manual · Anomaly Detection',
      detail: `Berat rata-rata ${avgPieceKg} kg/koli (${weightKg} kg untuk ${qty} koli) terlalu kecil/tidak wajar; indikasi salah input data atau deklarasi fiktif.`,
    });
  }

  const isLightCommodity = BENIGN_LIGHT_HINTS.some((k) => new RegExp(`(?<![a-z0-9])${k}(?![a-z0-9])`, 'i').test(descLower));
  const hasHeavyMetalTerm = /(besi|baja|logam|mesin|turbin|kompresor|valve|aki|baterai|timbal|steel|metal)/i.test(descLower);

  if (densityKgM3 !== null) {
    if (isLightCommodity && !hasHeavyMetalTerm && densityKgM3 >= 950) {
      issues.push({
        code: 'DENSITY_MISMATCH_CONCEALMENT',
        label: 'Anomali Kepadatan Ekstrem vs Deskripsi Ringan (Indikasi Penyelundupan)',
        severity: 0.92,
        mismatch: true,
        xraySignature: 'ARRAY_OF_DENSE_CELLS',
        regulation: 'ICAO Annex 17 §4.5 · IATA DGR Undeclared Cargo Profiling',
        detail: `Manifes menyebut barang ringan ("${desc}"), tetapi kepadatan ${densityKgM3} kg/m³ (${weightKg} kg / ${volCbm} m³ ≥ 950 kg/m³) setara muatan logam rapat / sel baterai / cairan kimia bertekanan.`,
      });
    } else if (!hasHeavyMetalTerm && densityKgM3 >= 2200) {
      issues.push({
        code: 'EXTREME_HIGH_DENSITY_PAYLOAD',
        label: 'Kepadatan Fisik Ekstrem (> 2.200 kg/m³)',
        severity: 0.85,
        mismatch: true,
        xraySignature: 'SHIELDED_HIGH_Z_BLOCK',
        regulation: 'ICAO Annex 17 §4.5 (High-Density Shielding Anomaly)',
        detail: `Kepadatan tercatat ${densityKgM3} kg/m³ (${weightKg} kg dalam ${volCbm} m³) melampaui ambang wajar kargo umum tanpa deklarasi material berat/logam.`,
      });
    } else if (volCbm >= 1.5 && densityKgM3 <= 12) {
      issues.push({
        code: 'IMPLAUSIBLE_LOW_DENSITY',
        label: 'Ketidaksesuaian Data Berat & Volume',
        severity: 0.62,
        mismatch: true,
        xraySignature: 'PRESSURIZED_CYLINDER',
        regulation: 'IATA e-AWB Data Consistency Rule',
        detail: `Kepadatan sangat rendah (${densityKgM3} kg/m³: ${weightKg} kg untuk ${volCbm} m³) mengindikasikan kesalahan atau manipulasi data berat/volume.`,
      });
    }
  }

  if ((commType === 'PHARMA' || commType === 'PERISHABLE') && /(besi|baja|oli|bensin|thinner|elektronik|baterai|kimia|cat)/i.test(descLower)) {
    issues.push({
      code: 'COMMODITY_CATEGORY_MISMATCH',
      label: 'Ketidaksesuaian Kategori Komoditas vs Deskripsi',
      severity: 0.82,
      mismatch: true,
      xraySignature: 'LIQUID_CONTAINER_DENSE',
      regulation: 'IATA Perishable / Healthcare Cargo Handling Regulation',
      detail: `Kategori dipilih ${commType}, namun deskripsi ("${desc}") tidak sesuai untuk kategori cold-chain/perishable.`,
    });
  }

  return {
    bad_data_detected: issues.length > 0,
    has_mismatch: issues.some((i) => i.mismatch),
    density_kg_m3: densityKgM3,
    avg_piece_kg: avgPieceKg,
    volume_cbm: volCbm,
    issues,
  };
}

// Tanda tangan X-Ray (hasil ekstraksi fitur dual-energy). Dipakai untuk membangkitkan data sintetis
// dan untuk mencocokkan anomali yang terbaca dengan kelas DG.
export const XRAY_SIGNATURES = {
  ARRAY_OF_DENSE_CELLS: {
    objectType: 'Susunan sel logam silindris/prismatik rapat (pola baterai)',
    zEff: 26.4,
    densityGcm3: 3.1,
    colorClass: 'BLUE_METALLIC',
    dgClassHint: ['LITHIUM_ION', 'LITHIUM_METAL'],
  },
  PRESSURIZED_CYLINDER: {
    objectType: 'Silinder berdinding logam tebal dengan rongga bertekanan',
    zEff: 21.8,
    densityGcm3: 2.4,
    colorClass: 'GREEN_INORGANIC',
    dgClassHint: ['AEROSOL', 'COMPRESSED_GAS'],
  },
  LIQUID_CONTAINER_DENSE: {
    objectType: 'Wadah berisi cairan dengan meniskus dan densitas anomali',
    zEff: 9.6,
    densityGcm3: 1.1,
    colorClass: 'ORANGE_ORGANIC_LIQUID',
    dgClassHint: ['FLAMMABLE_LIQUID', 'CORROSIVE', 'TOXIC_INFECTIOUS'],
  },
  DENSE_ORGANIC_MASS_WITH_WIRING: {
    objectType: 'Massa organik padat dengan kabel/sirkuit pemicu',
    zEff: 7.9,
    densityGcm3: 1.7,
    colorClass: 'ORANGE_ORGANIC_DENSE',
    dgClassHint: ['EXPLOSIVE', 'OXIDIZER'],
  },
  SHIELDED_HIGH_Z_BLOCK: {
    objectType: 'Blok berperisai timbal / material Z-efektif tinggi',
    zEff: 78.0,
    densityGcm3: 11.3,
    colorClass: 'BLACK_IMPENETRABLE',
    dgClassHint: ['RADIOACTIVE'],
  },
  DENSE_METALLIC_MASS: {
    objectType: 'Massa logam padat tidak teridentifikasi',
    zEff: 26.0,
    densityGcm3: 7.8,
    colorClass: 'BLUE_METALLIC',
    dgClassHint: ['MAGNETIZED_OR_DRY_ICE'],
  },
  NORMAL_ORGANIC_TEXTILE: {
    objectType: 'Material organik homogen (tekstil/kertas/kemasan karton)',
    zEff: 7.4,
    densityGcm3: 0.35,
    colorClass: 'ORANGE_ORGANIC',
    dgClassHint: [],
  },
  NORMAL_MIXED_GOODS: {
    objectType: 'Barang campuran umum (organik + komponen logam ringan)',
    zEff: 11.2,
    densityGcm3: 0.8,
    colorClass: 'GREEN_MIXED',
    dgClassHint: [],
  },
};
