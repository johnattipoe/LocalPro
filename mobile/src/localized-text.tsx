import { forwardRef, Children } from 'react';
import { Text as NativeText, TextInput as NativeTextInput, type TextInputProps, type TextProps } from 'react-native';

import { useLanguage } from '@/language-context';

export const LocalizedText = forwardRef<React.ComponentRef<typeof NativeText>, TextProps>(function LocalizedText({ children, accessibilityLabel, ...props }, ref) {
  const { t } = useLanguage();
  const translatedChildren = Children.map(children, (child) => typeof child === 'string' ? t(child) : child);
  return <NativeText ref={ref} {...props} accessibilityLabel={accessibilityLabel ? t(accessibilityLabel) : accessibilityLabel}>{translatedChildren}</NativeText>;
});

export const LocalizedTextInput = forwardRef<React.ComponentRef<typeof NativeTextInput>, TextInputProps>(function LocalizedTextInput({ placeholder, accessibilityLabel, ...props }, ref) {
  const { t } = useLanguage();
  return <NativeTextInput ref={ref} {...props} placeholder={placeholder ? t(placeholder) : placeholder} accessibilityLabel={accessibilityLabel ? t(accessibilityLabel) : accessibilityLabel} />;
});
