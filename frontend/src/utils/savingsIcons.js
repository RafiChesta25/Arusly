import {
  GraduationCap,
  Home,
  Laptop,
  Plane,
  Smartphone,
  Wallet,
} from 'lucide-vue-next'

// Daftar ikon target tabungan; harus sama dengan SavingsGoal::ICONS di backend.
export const savingsIconOptions = [
  { value: 'wallet', label: 'Dompet', component: Wallet },
  { value: 'plane', label: 'Liburan', component: Plane },
  { value: 'home', label: 'Rumah', component: Home },
  { value: 'education', label: 'Pendidikan', component: GraduationCap },
  { value: 'smartphone', label: 'Ponsel', component: Smartphone },
  { value: 'laptop', label: 'Laptop', component: Laptop },
]

const iconComponents = Object.fromEntries(
  savingsIconOptions.map((option) => [option.value, option.component]),
)

/**
 * Ikon pilihan pengguna diutamakan. Target lama tanpa ikon memakai
 * heuristik nama yang sama seperti sebelumnya, lalu Dompet sebagai fallback.
 */
export function resolveSavingsGoalIcon(icon, name = '') {
  if (iconComponents[icon]) return iconComponents[icon]

  const text = String(name).toLowerCase()
  if (/laptop|komputer|pc\b/.test(text)) return Laptop
  if (/handphone|\bhp\b|ponsel|phone/.test(text)) return Smartphone
  if (/libur|travel|wisata|bali|trip/.test(text)) return Plane
  if (/kuliah|sekolah|pendidikan|kursus/.test(text)) return GraduationCap
  if (/darurat|rumah/.test(text)) return Home
  return Wallet
}
