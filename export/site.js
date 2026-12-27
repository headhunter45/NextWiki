// SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
// SPDX-License-Identifier: AGPL-3.0-or-later
// The static site's only script: sortable Bases tables and search.
(function () {
	'use strict'

	function cellValue(cell) {
		var raw = cell.getAttribute('data-sort')
		var text = raw !== null ? raw : cell.textContent.trim()
		var number = Number(text)
		return text !== '' && !isNaN(number) ? number : text.toLowerCase()
	}

	function makeSortable(table) {
		var headers = table.querySelectorAll('thead th')
		headers.forEach(function (th, index) {
			th.tabIndex = 0
			function sort() {
				var ascending = th.getAttribute('aria-sort') !== 'ascending'
				headers.forEach(function (other) { other.removeAttribute('aria-sort') })
				th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending')
				table.querySelectorAll('tbody').forEach(function (body) {
					var rows = Array.prototype.slice.call(body.querySelectorAll('tr:not(.nw-base-group)'))
					rows.sort(function (a, b) {
						var x = cellValue(a.children[index])
						var y = cellValue(b.children[index])
						if (x === y) return 0
						if (typeof x === 'number' && typeof y === 'number') return ascending ? x - y : y - x
						return ascending ? String(x).localeCompare(String(y), undefined, { numeric: true }) : String(y).localeCompare(String(x), undefined, { numeric: true })
					})
					rows.forEach(function (row) { body.appendChild(row) })
				})
			}
			th.addEventListener('click', sort)
			th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort() } })
		})
	}

	function setupSearch() {
		var input = document.querySelector('.site-search')
		var main = document.querySelector('.site-main')
		var root = document.body.getAttribute('data-root') || './'
		if (!input || !main || !window.fetch) return
		input.hidden = false
		var index = null
		var original = main.innerHTML
		input.addEventListener('input', function () {
			var query = input.value.trim().toLowerCase()
			if (!query) { main.innerHTML = original; return }
			var run = function () {
				var hits = index.filter(function (p) { return (p.title + ' ' + p.text).toLowerCase().indexOf(query) !== -1 }).slice(0, 50)
				var list = document.createElement('ul')
				list.className = 'search-results'
				hits.forEach(function (hit) {
					var li = document.createElement('li')
					var a = document.createElement('a')
					a.href = root + hit.url
					a.textContent = hit.title
					var p = document.createElement('div')
					var at = hit.text.toLowerCase().indexOf(query)
					p.textContent = at === -1 ? hit.text.slice(0, 160) : '…' + hit.text.slice(Math.max(0, at - 60), at + 100) + '…'
					li.appendChild(a)
					li.appendChild(p)
					list.appendChild(li)
				})
				main.replaceChildren(list)
			}
			if (index) { run(); return }
			fetch(root + 'search.json').then(function (r) { return r.json() }).then(function (data) { index = data; run() }).catch(function () {})
		})
	}

	document.querySelectorAll('table.nw-sortable').forEach(makeSortable)
	setupSearch()
})()
