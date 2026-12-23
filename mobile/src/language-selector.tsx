import { Pressable, StyleSheet, View } from 'react-native';
import { languageNames, locales, useLanguage } from '@/language-context';
import { LocalizedText as Text } from '@/localized-text';
import { colors } from '@/theme/tokens';

export function LanguageSelector() {
  const { locale, setLocale, t } = useLanguage();
  return (
    <View style={styles.wrap} accessibilityRole="radiogroup" accessibilityLabel={t('App language')}>
      <Text style={styles.label}>App language</Text>
      <View style={styles.options}>
        {locales.map((item) => (
          <Pressable key={item} accessibilityRole="radio" accessibilityState={{ selected: locale === item }} onPress={() => setLocale(item)} style={[styles.option, locale === item && styles.selected]}>
            <Text style={[styles.optionText, locale === item && styles.selectedText]}>{languageNames[item]}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { gap: 8, marginVertical: 12 },
  label: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  options: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  option: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 18, borderWidth: 1, borderColor: '#d8e2f0', backgroundColor: colors.white },
  selected: { backgroundColor: colors.blue, borderColor: colors.blue },
  optionText: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  selectedText: { color: colors.white },
});
