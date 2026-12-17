export type Category = { name: string; symbol: string; tint: string; count: number };
export type Professional = { name: string; trade: string; service: string; rating: string; reviews: number; price: string; initials: string; verified: boolean };

export const categories: Category[] = [
  { name: 'Electrician', symbol: 'ϟ', tint: '#fff1dc', count: 24 },
  { name: 'Plumber', symbol: '♧', tint: '#e6f0ff', count: 18 },
  { name: 'Carpenter', symbol: '⚒', tint: '#fff0e1', count: 16 },
  { name: 'Mechanic', symbol: '◉', tint: '#eceaff', count: 12 },
  { name: 'Painter', symbol: '▰', tint: '#fff0e1', count: 11 },
  { name: 'Barber', symbol: '✂', tint: '#ebf5ff', count: 9 },
];

// Sample content keeps the first screens useful before the mobile API endpoints are added.
export const professionals: Professional[] = [
  { name: 'Kwame Mensah', trade: 'Electrician', service: 'Electrical repairs', rating: '4.8', reviews: 24, price: 'GH₵ 120', initials: 'KM', verified: true },
  { name: 'Ama Serwaa', trade: 'Plumber', service: 'Plumbing and pipe repair', rating: '4.9', reviews: 18, price: 'GH₵ 100', initials: 'AS', verified: true },
  { name: 'Bright Agyemang', trade: 'Carpenter', service: 'Furniture and woodwork', rating: '4.7', reviews: 13, price: 'GH₵ 150', initials: 'BA', verified: true },
];
