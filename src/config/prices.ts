// Indicative moving charges shown in the price table on city pages (modules/City/CityPrices.astro).
// One set of rates for every city. These are placeholders taken from the client's design reference
// (legaexpresslogistics.com) until SD Logistics confirms its own rates: change them here and rebuild.
export const priceColumns = ['1 BHK shifting', '2 BHK shifting', '3 BHK shifting', 'Car transport', 'Bike transport'] as const;

export const priceRows: { distance: string; rates: [string, string, string, string, string] }[] = [
  { distance: 'Within 20 km', rates: ['₹3,000 – ₹6,000', '₹5,000 – ₹9,000', '₹8,000 – ₹14,000', '₹3,000 – ₹6,000', '₹1,500 – ₹3,000'] },
  { distance: '20 – 100 km', rates: ['₹5,000 – ₹9,000', '₹8,000 – ₹14,000', '₹12,000 – ₹20,000', '₹5,000 – ₹9,000', '₹2,000 – ₹4,000'] },
  { distance: '100 – 300 km', rates: ['₹8,000 – ₹14,000', '₹12,000 – ₹20,000', '₹18,000 – ₹30,000', '₹7,000 – ₹12,000', '₹3,000 – ₹5,000'] },
  { distance: '300 – 500 km', rates: ['₹10,000 – ₹18,000', '₹15,000 – ₹25,000', '₹22,000 – ₹38,000', '₹9,000 – ₹15,000', '₹4,000 – ₹7,000'] },
  { distance: '500 – 1,000 km', rates: ['₹14,000 – ₹24,000', '₹20,000 – ₹35,000', '₹30,000 – ₹50,000', '₹12,000 – ₹20,000', '₹5,000 – ₹9,000'] },
  { distance: '1,000 – 1,500 km', rates: ['₹18,000 – ₹30,000', '₹25,000 – ₹42,000', '₹38,000 – ₹60,000', '₹15,000 – ₹25,000', '₹6,000 – ₹10,000'] },
  { distance: 'Above 1,500 km', rates: ['₹22,000 – ₹38,000', '₹30,000 – ₹50,000', '₹45,000 – ₹75,000', '₹18,000 – ₹30,000', '₹7,000 – ₹12,000'] },
];
