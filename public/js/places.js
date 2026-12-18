// Kota dan bandara yang bisa dipilih owner. lat/lon dalam derajat (selatan dan barat negatif).
// Dipakai untuk mengisi lokasi destinasi, kota keberangkatan paket, dan peta rute.
// Kota yang tidak ada di daftar tetap bisa dipakai: owner mengisi lat/lon sendiri.
export const CITIES = [
  // Indonesia
  ['Jakarta', 'Indonesia', -6.2, 106.85, 'CGK'], ['Bali', 'Indonesia', -8.41, 115.19, 'DPS'], ['Denpasar', 'Indonesia', -8.65, 115.22, 'DPS'],
  ['Yogyakarta', 'Indonesia', -7.8, 110.37, 'YIA'], ['Surabaya', 'Indonesia', -7.25, 112.75, 'SUB'], ['Bandung', 'Indonesia', -6.92, 107.61, 'BDO'],
  ['Medan', 'Indonesia', 3.59, 98.67, 'KNO'], ['Danau Toba', 'Indonesia', 2.69, 98.88, 'DTB'], ['Padang', 'Indonesia', -0.95, 100.35, 'PDG'],
  ['Banda Aceh', 'Indonesia', 5.55, 95.32, 'BTJ'], ['Palembang', 'Indonesia', -2.98, 104.76, 'PLM'], ['Bandar Lampung', 'Indonesia', -5.43, 105.26, 'TKG'],
  ['Belitung', 'Indonesia', -2.75, 107.75, 'TJQ'], ['Batam', 'Indonesia', 1.08, 104.03, 'BTH'], ['Semarang', 'Indonesia', -6.97, 110.42, 'SRG'],
  ['Malang', 'Indonesia', -7.98, 112.63, 'MLG'], ['Banyuwangi', 'Indonesia', -8.22, 114.37, 'BWX'], ['Lombok', 'Indonesia', -8.65, 116.32, 'LOP'],
  ['Labuan Bajo', 'Indonesia', -8.5, 119.89, 'LBJ'], ['Sumba', 'Indonesia', -9.65, 119.4, 'TMC'], ['Kupang', 'Indonesia', -10.17, 123.6, 'KOE'],
  ['Makassar', 'Indonesia', -5.15, 119.43, 'UPG'], ['Toraja', 'Indonesia', -2.97, 119.9, 'TRT'], ['Manado', 'Indonesia', 1.47, 124.84, 'MDC'],
  ['Wakatobi', 'Indonesia', -5.32, 123.6, 'WNI'], ['Balikpapan', 'Indonesia', -1.27, 116.83, 'BPN'], ['Derawan', 'Indonesia', 2.29, 118.25, 'BEJ'],
  ['Pontianak', 'Indonesia', -0.03, 109.33, 'PNK'], ['Ambon', 'Indonesia', -3.7, 128.18, 'AMQ'], ['Ternate', 'Indonesia', 0.79, 127.38, 'TTE'],
  ['Raja Ampat', 'Indonesia', -0.23, 130.52, 'SOQ'], ['Sorong', 'Indonesia', -0.88, 131.25, 'SOQ'], ['Jayapura', 'Indonesia', -2.53, 140.72, 'DJJ'],
  // Asia Tenggara
  ['Singapura', 'Singapura', 1.35, 103.82, 'SIN'], ['Kuala Lumpur', 'Malaysia', 3.14, 101.69, 'KUL'], ['Penang', 'Malaysia', 5.41, 100.33, 'PEN'],
  ['Langkawi', 'Malaysia', 6.35, 99.8, 'LGK'], ['Kota Kinabalu', 'Malaysia', 5.98, 116.07, 'BKI'], ['Bangkok', 'Thailand', 13.76, 100.5, 'BKK'],
  ['Phuket', 'Thailand', 7.88, 98.39, 'HKT'], ['Chiang Mai', 'Thailand', 18.79, 98.98, 'CNX'], ['Krabi', 'Thailand', 8.09, 98.91, 'KBV'],
  ['Hanoi', 'Vietnam', 21.03, 105.85, 'HAN'], ['Ho Chi Minh', 'Vietnam', 10.82, 106.63, 'SGN'], ['Da Nang', 'Vietnam', 16.05, 108.2, 'DAD'],
  ['Siem Reap', 'Kamboja', 13.36, 103.86, 'SAI'], ['Phnom Penh', 'Kamboja', 11.56, 104.92, 'PNH'], ['Luang Prabang', 'Laos', 19.89, 102.13, 'LPQ'],
  ['Yangon', 'Myanmar', 16.87, 96.2, 'RGN'], ['Manila', 'Filipina', 14.6, 120.98, 'MNL'], ['Cebu', 'Filipina', 10.32, 123.89, 'CEB'],
  ['Palawan', 'Filipina', 9.74, 118.74, 'PPS'], ['Boracay', 'Filipina', 11.97, 121.92, 'MPH'], ['Bandar Seri Begawan', 'Brunei', 4.9, 114.94, 'BWN'],
  ['Dili', 'Timor Leste', -8.56, 125.57, 'DIL'],
  // Asia Timur
  ['Tokyo', 'Jepang', 35.69, 139.69, 'HND'], ['Kyoto', 'Jepang', 35.01, 135.77, 'KIX'], ['Osaka', 'Jepang', 34.69, 135.5, 'KIX'],
  ['Hokkaido (Sapporo)', 'Jepang', 43.06, 141.35, 'CTS'], ['Fukuoka', 'Jepang', 33.59, 130.4, 'FUK'], ['Okinawa', 'Jepang', 26.21, 127.68, 'OKA'],
  ['Nagoya', 'Jepang', 35.18, 136.91, 'NGO'], ['Seoul', 'Korea Selatan', 37.57, 126.98, 'ICN'], ['Busan', 'Korea Selatan', 35.18, 129.08, 'PUS'],
  ['Jeju', 'Korea Selatan', 33.5, 126.53, 'CJU'], ['Beijing', 'Tiongkok', 39.9, 116.4, 'PEK'], ['Shanghai', 'Tiongkok', 31.23, 121.47, 'PVG'],
  ['Guangzhou', 'Tiongkok', 23.13, 113.26, 'CAN'], ['Chengdu', 'Tiongkok', 30.57, 104.07, 'TFU'], ['Zhangjiajie', 'Tiongkok', 29.12, 110.48, 'DYG'],
  ['Hong Kong', 'Hong Kong', 22.32, 114.17, 'HKG'], ['Makau', 'Makau', 22.2, 113.55, 'MFM'], ['Taipei', 'Taiwan', 25.03, 121.57, 'TPE'],
  // Asia Selatan dan Tengah
  ['Maldives (Male)', 'Maladewa', 4.18, 73.51, 'MLE'], ['Kolombo', 'Sri Lanka', 6.93, 79.86, 'CMB'], ['New Delhi', 'India', 28.61, 77.21, 'DEL'],
  ['Agra', 'India', 27.18, 78.01, 'AGR'], ['Mumbai', 'India', 19.08, 72.88, 'BOM'], ['Goa', 'India', 15.5, 73.83, 'GOI'],
  ['Kathmandu', 'Nepal', 27.72, 85.32, 'KTM'], ['Thimphu', 'Bhutan', 27.47, 89.64, 'PBH'], ['Tashkent', 'Uzbekistan', 41.3, 69.24, 'TAS'],
  ['Samarkand', 'Uzbekistan', 39.65, 66.96, 'SKD'], ['Almaty', 'Kazakhstan', 43.24, 76.89, 'ALA'],
  // Timur Tengah
  ['Istanbul', 'Turki', 41.01, 28.98, 'IST'], ['Cappadocia', 'Turki', 38.64, 34.83, 'NAV'], ['Antalya', 'Turki', 36.9, 30.7, 'AYT'],
  ['Mekkah', 'Arab Saudi', 21.42, 39.83, 'JED'], ['Madinah', 'Arab Saudi', 24.47, 39.61, 'MED'], ['Jeddah', 'Arab Saudi', 21.49, 39.19, 'JED'],
  ['AlUla', 'Arab Saudi', 26.62, 37.92, 'ULH'], ['Dubai', 'Uni Emirat Arab', 25.2, 55.27, 'DXB'], ['Abu Dhabi', 'Uni Emirat Arab', 24.45, 54.38, 'AUH'],
  ['Doha', 'Qatar', 25.29, 51.53, 'DOH'], ['Muscat', 'Oman', 23.59, 58.41, 'MCT'], ['Amman', 'Yordania', 31.95, 35.93, 'AMM'],
  ['Petra', 'Yordania', 30.33, 35.44, 'AQJ'], ['Kairo', 'Mesir', 30.04, 31.24, 'CAI'], ['Luxor', 'Mesir', 25.69, 32.64, 'LXR'],
  // Eropa
  ['London', 'Inggris', 51.51, -0.13, 'LHR'], ['Edinburgh', 'Skotlandia', 55.95, -3.19, 'EDI'], ['Paris', 'Prancis', 48.86, 2.35, 'CDG'],
  ['Nice', 'Prancis', 43.7, 7.27, 'NCE'], ['Amsterdam', 'Belanda', 52.37, 4.9, 'AMS'], ['Brussel', 'Belgia', 50.85, 4.35, 'BRU'],
  ['Berlin', 'Jerman', 52.52, 13.4, 'BER'], ['Munich', 'Jerman', 48.14, 11.58, 'MUC'], ['Frankfurt', 'Jerman', 50.11, 8.68, 'FRA'],
  ['Zurich', 'Swiss', 47.38, 8.54, 'ZRH'], ['Interlaken', 'Swiss', 46.69, 7.86, 'ZRH'], ['Wina', 'Austria', 48.21, 16.37, 'VIE'],
  ['Praha', 'Ceko', 50.08, 14.44, 'PRG'], ['Budapest', 'Hungaria', 47.5, 19.04, 'BUD'], ['Roma', 'Italia', 41.9, 12.5, 'FCO'],
  ['Milan', 'Italia', 45.46, 9.19, 'MXP'], ['Venesia', 'Italia', 45.44, 12.32, 'VCE'], ['Florence', 'Italia', 43.77, 11.26, 'FLR'],
  ['Barcelona', 'Spanyol', 41.39, 2.17, 'BCN'], ['Madrid', 'Spanyol', 40.42, -3.7, 'MAD'], ['Lisbon', 'Portugal', 38.72, -9.14, 'LIS'],
  ['Athena', 'Yunani', 37.98, 23.73, 'ATH'], ['Santorini', 'Yunani', 36.39, 25.46, 'JTR'], ['Kopenhagen', 'Denmark', 55.68, 12.57, 'CPH'],
  ['Oslo', 'Norwegia', 59.91, 10.75, 'OSL'], ['Tromso', 'Norwegia', 69.65, 18.96, 'TOS'], ['Stockholm', 'Swedia', 59.33, 18.07, 'ARN'],
  ['Helsinki', 'Finlandia', 60.17, 24.94, 'HEL'], ['Rovaniemi', 'Finlandia', 66.5, 25.73, 'RVN'], ['Reykjavik', 'Islandia', 64.15, -21.94, 'KEF'],
  ['Moskow', 'Rusia', 55.76, 37.62, 'SVO'],
  // Australia dan Pasifik
  ['Sydney', 'Australia', -33.87, 151.21, 'SYD'], ['Melbourne', 'Australia', -37.81, 144.96, 'MEL'], ['Perth', 'Australia', -31.95, 115.86, 'PER'],
  ['Brisbane', 'Australia', -27.47, 153.03, 'BNE'], ['Gold Coast', 'Australia', -28.02, 153.4, 'OOL'], ['Darwin', 'Australia', -12.46, 130.84, 'DRW'],
  ['Cairns', 'Australia', -16.92, 145.77, 'CNS'], ['Auckland', 'Selandia Baru', -36.85, 174.76, 'AKL'], ['Queenstown', 'Selandia Baru', -45.03, 168.66, 'ZQN'],
  ['Fiji (Nadi)', 'Fiji', -17.8, 177.42, 'NAN'],
  // Amerika dan Afrika
  ['New York', 'Amerika Serikat', 40.71, -74.01, 'JFK'], ['Los Angeles', 'Amerika Serikat', 34.05, -118.24, 'LAX'], ['San Francisco', 'Amerika Serikat', 37.77, -122.42, 'SFO'],
  ['Las Vegas', 'Amerika Serikat', 36.17, -115.14, 'LAS'], ['Hawaii (Honolulu)', 'Amerika Serikat', 21.31, -157.86, 'HNL'], ['Vancouver', 'Kanada', 49.28, -123.12, 'YVR'],
  ['Toronto', 'Kanada', 43.65, -79.38, 'YYZ'], ['Cancun', 'Meksiko', 21.16, -86.85, 'CUN'], ['Rio de Janeiro', 'Brasil', -22.91, -43.17, 'GIG'],
  ['Cusco', 'Peru', -13.53, -71.97, 'CUZ'], ['Buenos Aires', 'Argentina', -34.6, -58.38, 'EZE'], ['Marrakesh', 'Maroko', 31.63, -7.99, 'RAK'],
  ['Cape Town', 'Afrika Selatan', -33.92, 18.42, 'CPT'], ['Nairobi', 'Kenya', -1.29, 36.82, 'NBO'], ['Zanzibar', 'Tanzania', -6.16, 39.19, 'ZNZ'],
  ['Mauritius', 'Mauritius', -20.16, 57.5, 'MRU'], ['Seychelles', 'Seychelles', -4.62, 55.45, 'SEZ'],
].map(([name, country, lat, lon, code]) => ({ name, country, lat, lon, code }));

const norm = (s) => String(s || '').toLowerCase().replace(/\s*\(.*?\)\s*/g, ' ').replace(/[^a-z0-9]+/g, ' ').trim();

export const cityLabel = (c) => `${c.name}, ${c.country}`;
export function findCity(text) {
  const t = norm(text);
  if (!t) return null;
  return CITIES.find((c) => norm(cityLabel(c)) === t) || CITIES.find((c) => norm(c.name) === t)
    || (t.length >= 3 && CITIES.find((c) => norm(c.name).startsWith(t)))
    // "Hanoi dan Halong" or "Bali Ubud": the name starts with a known city
    || [...CITIES].sort((a, b) => norm(b.name).length - norm(a.name).length).find((c) => t.startsWith(norm(c.name) + ' '))
    // a country with only one place in the list, like Maladewa
    || CITIES.find((c) => norm(c.country) === t && CITIES.filter((x) => x.country === c.country).length === 1)
    || null;
}
// Kota keberangkatan paket ditulis "Jakarta (CGK)". Kode bandara dicari dulu, lalu nama kota.
export function findOrigin(origin) {
  const m = /\(([A-Z]{3})\)/.exec(origin || '');
  const city = String(origin || '').replace(/\s*\([A-Z]{3}\)\s*/, '').trim();
  const byName = city && CITIES.filter((c) => norm(c.name) === norm(city));
  if (m) return (byName || []).find((c) => c.code === m[1]) || CITIES.find((c) => c.code === m[1]) || (byName && byName[0]) || null;
  return (byName && byName[0]) || null;
}
export const originOptions = () => {
  const seen = new Set();
  return CITIES.filter((c) => !seen.has(c.code) && seen.add(c.code)).map((c) => `${c.name.replace(/\s*\(.*\)/, '')} (${c.code})`);
};
