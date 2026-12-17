const base = require('./app.json').expo;
const projectId = process.env.EXPO_PUBLIC_EAS_PROJECT_ID || base.extra?.eas?.projectId;

module.exports = {
  expo: {
    ...base,
    extra: {
      ...base.extra,
      ...(projectId ? { eas: { ...base.extra?.eas, projectId } } : {}),
    },
  },
};
