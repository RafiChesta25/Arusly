// zxcvbn-ts is loaded on demand: the auth bundle stays small and the
// dictionaries only arrive after the user starts typing a password.
let loader

function loadZxcvbn() {
  loader ??= Promise.all([
    import('@zxcvbn-ts/core'),
    import('@zxcvbn-ts/language-common'),
  ]).then(([core, common]) => new core.ZxcvbnFactory({
    dictionary: common.dictionary,
    graphs: common.adjacencyGraphs,
  }))

  return loader
}

export const STRENGTH_LABELS = [
  'Sangat Lemah',
  'Lemah',
  'Cukup',
  'Kuat',
  'Sangat Kuat',
]

// zxcvbn returns 0-4. It covers common/patterned passwords, not leaked-password
// databases. Nothing leaves the browser and the score is advisory only.
export async function scorePassword(password) {
  if (!password) return null

  try {
    const zxcvbn = await loadZxcvbn()

    return zxcvbn.check(password).score
  } catch {
    // The meter must never block registration if the chunk fails to load.
    return null
  }
}
