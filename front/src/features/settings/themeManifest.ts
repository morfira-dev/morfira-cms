import type { InstallThemeRequest } from '../pages/catalogApi'

export const themeManifestMaxBytes = 16 * 1024

export function parseThemeManifest(contents: string): InstallThemeRequest | null {
  const input: unknown = JSON.parse(contents)
  if (!isObject(input) || Object.keys(input).length !== 5) return null

  const { formatVersion, id, name, version, palette } = input
  if (formatVersion !== 1 || typeof id !== 'string' || typeof name !== 'string' || typeof version !== 'string') return null
  if (!isObject(palette) || Object.keys(palette).length !== 4) return null

  const { background, surface, text, accent } = palette
  if (!isHexColor(background) || !isHexColor(surface) || !isHexColor(text) || !isHexColor(accent)) return null

  return { formatVersion, id, name, version, palette: { background, surface, text, accent } }
}

function isObject(input: unknown): input is Record<string, unknown> {
  return input !== null && typeof input === 'object' && !Array.isArray(input)
}

function isHexColor(input: unknown): input is string {
  return typeof input === 'string' && input.length === 7 && /^#[0-9a-f]{6}$/i.test(input)
}
