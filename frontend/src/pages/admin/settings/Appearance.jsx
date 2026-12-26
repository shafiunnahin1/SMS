import ThemeEditor from '../../../theme/ThemeEditor'

// D374 THM.1 /admin/settings/appearance: a page does not read the look's own keys (docs/UI-PACKS.md), so the editor lives in theme/
export default function Appearance() {
  return <ThemeEditor />
}
