import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import bn from './bn.json'
import en from './en.json'

// ভাষা URL থেকে ঠিক হয়: /bn/... = বাংলা, বাকি সব = English (ডিফল্ট)
const initial = window.location.pathname === '/bn' || window.location.pathname.startsWith('/bn/') ? 'bn' : 'en'

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en }, bn: { translation: bn } },
  lng: initial,
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
})

export default i18n
