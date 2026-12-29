            /*
             * Pure search helpers, kept free of Blade and Alpine so the test
             * suite can run this exact file under Node.
             */
            const WORD_BOUNDARY = /[\s\-_/:.,()\[\]]/
            const COMBINING_MARK = /[̀-ͯ]/g

            /**
             * Lowercase and strip accents so "resume" finds "Résumé". The map
             * points every folded character back at its index in the original,
             * which is what highlighting needs.
             */
            function fold(value) {
                const source = String(value ?? '')
                const map = []
                let text = ''

                for (let i = 0; i < source.length; i++) {
                    const folded = source[i].normalize('NFD').replace(COMBINING_MARK, '').toLowerCase()

                    for (let j = 0; j < folded.length; j++) {
                        text += folded[j]
                        map.push(i)
                    }
                }

                return { text, map }
            }

            function foldTerm(value) {
                return fold(value).text.trim()
            }

            /**
             * The url, or null when following it would run a script. Matches
             * CommandItem::safeUrl(), and also covers pins saved by an older version.
             */
            function safeUrl(url) {
                if (!url) return null

                return /^(?:javascript|data|vbscript):/i.test(String(url).replace(/[\x00-\x20]+/g, '')) ? null : url
            }

            function fuzzyFolded(needle, hay) {
                const exact = hay.indexOf(needle)

                if (exact !== -1) {
                    const positions = []
                    for (let i = 0; i < needle.length; i++) positions.push(exact + i)

                    let score = 120 - exact
                    if (exact === 0) score += 60
                    else if (WORD_BOUNDARY.test(hay[exact - 1])) score += 35

                    return { score, positions }
                }

                const positions = []
                let score = 0
                let hayIndex = 0
                let run = 0

                for (let i = 0; i < needle.length; i++) {
                    const found = hay.indexOf(needle[i], hayIndex)
                    if (found === -1) return null

                    let points = 8
                    if (found === 0) points += 25
                    else if (WORD_BOUNDARY.test(hay[found - 1])) points += 18

                    if (found === hayIndex && i > 0) {
                        run += 1
                        points += run * 6
                    } else {
                        run = 0
                        points -= Math.min(found - hayIndex, 8)
                    }

                    score += points
                    positions.push(found)
                    hayIndex = found + 1
                }

                return { score: Math.max(score, 1), positions }
            }

            /**
             * Subsequence match with bonuses for prefixes, word starts and runs.
             * The needle must already be folded. Returns null when it is not
             * present at all, otherwise a score plus the matched positions in
             * the original haystack.
             */
            function fuzzy(needle, haystack) {
                if (!needle) return { score: 0, positions: [] }
                if (!haystack) return null

                const { text, map } = fold(haystack)
                const match = fuzzyFolded(needle, text)

                if (!match) return null

                return {
                    score: match.score,
                    positions: [...new Set(match.positions.map((position) => map[position]))],
                }
            }

            /**
             * Best weighted match of one needle across a command's fields.
             * Positions come from the highlighted field (the label) whenever it
             * matched, even if another field scored higher.
             */
            function bestFieldMatch(needle, fields) {
                let score = -1
                let positions = null

                for (const field of fields) {
                    const values = Array.isArray(field.value) ? field.value : [field.value]

                    for (const value of values) {
                        if (!value) continue

                        const match = fuzzy(needle, value)
                        if (!match) continue

                        score = Math.max(score, match.score * (field.weight ?? 1))

                        if (field.highlight && (!positions || match.positions.length > positions.length)) {
                            positions = match.positions
                        }
                    }
                }

                return score < 0 ? null : { score, positions: positions ?? [] }
            }

            /**
             * Scores a folded search term against a command's fields.
             *
             * The whole term is tried first. When it has several words, each
             * word may also match on its own, in any order and in any field,
             * so "user create" finds "Create User" and "orders jane" finds a
             * record titled Jane in the Orders group.
             */
            function scoreFields(term, fields) {
                const whole = bestFieldMatch(term, fields)
                const words = term.split(/\s+/).filter(Boolean)

                if (words.length < 2) return whole

                let score = 0
                const positions = new Set()

                for (const word of words) {
                    const match = bestFieldMatch(word, fields)
                    if (!match) return whole

                    score += match.score
                    match.positions.forEach((position) => positions.add(position))
                }

                // Every word matched, but not as one run, so a hair under a contiguous match.
                const split = { score: score * 0.9, positions: [...positions].sort((a, b) => a - b) }

                return !whole || split.score > whole.score ? split : whole
            }

            function escapeHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, (c) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
                }[c]))
            }

            /**
             * Escape first, then wrap matched characters. Labels come from
             * application code and translations, so they are never trusted.
             */
            function highlight(label, positions) {
                const safe = String(label ?? '')
                if (!positions || !positions.length) return escapeHtml(safe)

                const marked = new Set(positions)
                let html = ''
                let open = false

                for (let i = 0; i < safe.length; i++) {
                    const hit = marked.has(i)
                    if (hit && !open) { html += '<mark class="fi-cp-mark">'; open = true }
                    if (!hit && open) { html += '</mark>'; open = false }
                    html += escapeHtml(safe[i])
                }

                return open ? html + '</mark>' : html
            }
