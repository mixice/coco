/*
 * CoCo Admin — 后台管理功能
 */

const API_BASE = '/api'
const TOKEN_KEY = 'coco_admin_token'

// ─── API 封装 ───
async function api(path, options = {}) {
	const token = getCookie(TOKEN_KEY)
	const headers = { 'Content-Type': 'application/json', ...options.headers }
	if (token) headers['Authorization'] = `Bearer ${token}`
	try {
		const res = await fetch(API_BASE + path, { ...options, headers })
		const data = await res.json()
		if (res.status === 401 && location.pathname.indexOf('login') === -1) {
			setCookie(TOKEN_KEY, '', -1)
			location.href = '/admin/login.php'
			return null
		}
		return data
	} catch (e) {
		Uigg.tip('网络错误')
		return null
	}
}

// ─── 页面初始化 ───
ready(() => {
	const { $, $$ } = Uigg

	// 侧边栏切换
	$$('.sider-toggle').forEach(el => {
		el.addEventListener('click', () => {
			const sider = $('.sider')
			sider.style.display = sider.offsetParent ? 'none' : ''
		})
	})

	const pageName = location.pathname.split('/').pop().split('.')[0] || 'index'

	// 菜单高亮
	$$(`.sider a[href="${pageName}.php"]`).forEach(el => {
		const group = el.closest('fold-group')
		if (group) group.classList.add('active')
	})

	// 退出登录
	$$('.sider a[href="login.php"]').forEach(el => {
		el.addEventListener('click', e => {
			e.preventDefault()
			setCookie(TOKEN_KEY, '', -1)
			location.href = '/admin/login.php'
		})
	})

	// 非登录页检查鉴权
	if (pageName !== 'login' && !getCookie(TOKEN_KEY)) {
		location.href = '/admin/login.php'
		return
	}

	// 页面分发
	const pages = { login: initLogin, index: initIndex, user: initUser, order: initOrder, consume: initConsume, model: initModel }
	pages[pageName]?.()
})

// ─── 登录页 ───
function initLogin() {
	const { $ } = Uigg
	const form = $('.login-form')
	if (!form) return
	const accountInput = form.querySelector('input[type="text"]')
	const pwdInput = form.querySelector('input[type="password"]')
	const btn = form.querySelector('.btn')
	if (!accountInput || !pwdInput || !btn) return

	const doLogin = async () => {
		const account = accountInput.value.trim()
		const password = pwdInput.value
		if (!account || !password) { Uigg.tip('请输入邮箱和密码'); return }
		btn.style.opacity = '0.6'
		btn.style.pointerEvents = 'none'
		const data = await api('/auth/login', {
			method: 'POST',
			body: JSON.stringify({ account, password })
		})
		btn.style.opacity = ''
		btn.style.pointerEvents = ''
		if (data?.ok) {
			setCookie(TOKEN_KEY, data.access_token, 168)
			Uigg.tip('登录成功')
			setTimeout(() => location.href = '/admin/index.php', 600)
		} else {
			Uigg.tip(data?.error || '登录失败')
		}
	}
	btn.addEventListener('click', doLogin)
	pwdInput.addEventListener('keydown', e => { if (e.key === 'Enter') doLogin() })
	accountInput.addEventListener('keydown', e => { if (e.key === 'Enter') pwdInput.focus() })
}

// ─── 首页仪表盘 ───
async function initIndex() {
	const { $ } = Uigg
	const data = await api('/admin/stats')
	if (!data?.ok) return
	const s = data

	const statsEl = $('.statistics')
	if (statsEl) {
		statsEl.innerHTML = `
			<li><span>用户总数</span><h3>${s.users.total}</h3></li>
			<li><span>今日新增</span><h3 class="co-orange">${s.users.new_today}</h3></li>
			<li><span>总积分</span><h3>${s.credits.total}</h3></li>
			<li><span>今日充值</span><h3 class="co-green">${s.credits.recharged_today}</h3></li>
		`
	}
}

// ─── 用户管理 ───
function initUser() {
	const { $ } = Uigg
	const tbody = $('.table tbody')
	const pageEl = $('page')
	const searchForm = $('.form.filter')
	const searchInput = searchForm?.querySelector('input')
	let curPage = 1
	let keyword = ''

	// 分页改为 AJAX 模式
	if (pageEl) {
		pageEl.removeAttribute('param')
		pageEl.addEventListener('pagechange', e => loadUsers(e.detail.page))
	}

	// 搜索
	if (searchForm) {
		const btn = searchForm.querySelector('[submit]')
		btn?.addEventListener('click', e => {
			e.preventDefault()
			keyword = searchInput.value.trim()
			loadUsers(1)
		})
		searchInput?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); keyword = searchInput.value.trim(); loadUsers(1) } })
	}

	async function loadUsers(page = 1) {
		curPage = page
		let url = `/admin/users?page=${page}&limit=10`
		if (keyword) url += `&keyword=${encodeURIComponent(keyword)}`
		const data = await api(url)
		if (!data?.ok) { Uigg.tip(data?.error || '加载失败'); return }

		const items = data.items || []
		const pg = data.pagination
		if (!items.length) return state('.item', 'empty', '暂无用户')

		tbody.innerHTML = items.map(u => `
			<tr>
				<td>${u.uid}</td>
				<td>${u.email}</td>
				<td class="${u.credits > 0 ? 'co-red' : 'co-ccc'}">${u.credits}</td>
				<td>${u.created_at}</td>
				<td>
					<a class="ico ico-counter" clue="调整积分" data-credits="${u.id}"></a>
					<a class="ico ico-delete co-red" clue="删除" data-delete="${u.id}"></a>
				</td>
			</tr>
		`).join('')
		Uigg.$$('.item > load, .item > empty, .item > error').forEach(el => el.hidden = true)

		if (pageEl) {
			pageEl.setAttribute('total', pg.total)
			pageEl.setAttribute('page', pg.page)
		}
	}

	// 操作事件委托
	tbody?.addEventListener('click', async e => {
		const deleteBtn = e.target.closest('[data-delete]')
		const creditsBtn = e.target.closest('[data-credits]')

		if (deleteBtn) {
			const uid = deleteBtn.dataset.delete
			if (!await Uigg.confirm('确定删除该用户？')) return
			const data = await api(`/admin/users/${uid}/status`, { method: 'PUT', body: JSON.stringify({ status: 'deleted' }) })
			if (data?.ok) { Uigg.tip('已删除'); loadUsers(curPage) }
			else Uigg.tip(data?.error || '操作失败')
			return
		}

		if (!creditsBtn) return
		const uid = creditsBtn.dataset.credits
		const input = await Uigg.prompt('输入积分调整数额（正数增加，负数减少）')
		if (input === null) return
		const num = parseInt(input)
		if (isNaN(num) || num === 0) { Uigg.tip('请输入非零整数'); return }
		const data = await api(`/admin/users/${uid}/credits`, { method: 'PUT', body: JSON.stringify({ amount: num }) })
		if (data?.ok) { Uigg.tip('积分已调整'); loadUsers(curPage) }
		else Uigg.tip(data?.error || '操作失败')
	})

	loadUsers(1)
}

// ─── 交易记录 ───
function initOrder() {
	const { $ } = Uigg
	initTxTable($, ['recharge', 'admin_adjust'])
}

function initConsume() {
	const { $ } = Uigg
	initTxTable($, [])  // 空数组 = 排除 recharge 和 admin_adjust
}

function initTxTable($, actions) {
	const isExclude = !actions.length
	const tbody = $('.table tbody')
	const pageEl = $('page')
	const searchForm = $('.form.filter')
	const searchInput = searchForm?.querySelector('input')
	let curPage = 1
	let keyword = ''

	if (pageEl) {
		pageEl.removeAttribute('param')
		pageEl.addEventListener('pagechange', e => loadTx(e.detail.page))
	}

	if (searchForm) {
		const btn = searchForm.querySelector('[submit]')
		btn?.addEventListener('click', e => {
			e.preventDefault()
			keyword = searchInput.value.trim()
			loadTx(1)
		})
		searchInput?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); keyword = searchInput.value.trim(); loadTx(1) } })
	}

	async function loadTx(page = 1) {
		curPage = page
		let url = `/admin/transactions?page=${page}&limit=10`
		if (keyword) url += `&keyword=${encodeURIComponent(keyword)}`
		const data = await api(url)
		if (!data?.ok) { Uigg.tip(data?.error || '加载失败'); return }

		const items = isExclude
			? (data.items || []).filter(t => t.action !== 'recharge' && t.action !== 'admin_adjust')
			: (data.items || []).filter(t => actions.includes(t.action))
		const pg = data.pagination
		if (!items.length) return state('.item', 'empty', isExclude ? '暂无消费记录' : '暂无订单')

		const actionLabel = { recharge: '充值', chat: '对话', conversation: '对话', stt: '语音识别', tts: '语音合成', admin_adjust: '管理员调整' }
		tbody.innerHTML = items.map(t => `
			<tr>
				<td>${t.order_no || t.id.slice(0, 8)}</td>
				<td>${t.username || t.user_id.slice(0, 8)}</td>
				<td class="${t.amount > 0 ? 'co-green' : 'co-red'}">${t.amount > 0 ? '+' : ''}${t.amount}</td>
				<td>${actionLabel[t.action] || t.action}</td>
				<td>${t.created_at}</td>
				<td>${t.description || '-'}</td>
			</tr>
		`).join('')
		Uigg.$$('.item > load, .item > empty, .item > error').forEach(el => el.hidden = true)

		if (pageEl) {
			pageEl.setAttribute('total', pg.total)
			pageEl.setAttribute('page', pg.page)
		}
	}

	loadTx(1)
}

// ─── 大模型管理 ───
function initModel() {
	const { $ } = Uigg
	const tbody = $('.table tbody')
	const addPop = $('[pop="add"]')
	const editPop = $('[pop="edit"]')

	// 添加按钮：清空表单
	$('.contant .title .btn[pop="add"]')?.addEventListener('click', () => {
		const form = addPop?.querySelector('.form')
		if (!form) return
		form.querySelectorAll('input').forEach(el => el.value = '')
		form.dataset.editId = ''
	})

	// 弹窗确认（事件委托）
	document.addEventListener('click', async e => {
		const btn = e.target.closest('.save-model')
		if (!btn) return

		const popEl = btn.closest('pop')
		const popName = popEl?.getAttribute('pop')
		if (!popName || (popName !== 'add' && popName !== 'edit')) return

		const form = popEl.querySelector('.form')
		const name = form.querySelector('[name="name"]').value.trim()
		const model = form.querySelector('[name="model"]').value.trim()
		const url = form.querySelector('[name="url"]').value.trim()
		const key = form.querySelector('[name="key"]').value.trim()
		const price = form.querySelector('[name="price"]').value.trim()
		if (!name || !model || !url) return Uigg.tip('请填写完整')

		const editId = form.dataset.editId
		const method = editId ? 'PUT' : 'POST'
		const path = editId ? `/admin/models/${editId}` : '/admin/models'
		const data = await api(path, { method, body: JSON.stringify({ name, model, url, key, price }) })
		if (data?.ok) {
			Uigg.tip(editId ? '已修改' : '已添加')
			popEl.style.display = 'none'
			await loadModels()
		} else {
			Uigg.tip(data?.error || '操作失败')
		}
	})

	// 列表事件委托
	tbody?.addEventListener('click', async e => {
		const editBtn = e.target.closest('[data-edit]')
		const deleteBtn = e.target.closest('[data-delete]')

		if (editBtn) {
			const id = editBtn.dataset.edit
			const data = await api('/admin/models')
			if (!data?.ok) return
			const m = data.items.find(x => x.id === id)
			if (!m) return
			const form = editPop?.querySelector('.form')
			if (!form) return
			form.querySelector('[name="name"]').value = m.name
			form.querySelector('[name="model"]').value = m.model
			form.querySelector('[name="url"]').value = m.url
			form.querySelector('[name="key"]').value = m.api_key
			form.querySelector('[name="price"]').value = m.price || '0.01'
			form.dataset.editId = id
			editPop.style.display = 'block'
		}

		if (deleteBtn) {
			const id = deleteBtn.dataset.delete
			if (!await Uigg.confirm('确定删除该模型？')) return
			const data = await api(`/admin/models/${id}`, { method: 'DELETE', body: '{}' })
			if (data?.ok) { Uigg.tip('已删除'); loadModels() }
			else Uigg.tip(data?.error || '删除失败')
		}
	})

	async function loadModels() {
		const data = await api('/admin/models')
		if (!data?.ok) { Uigg.tip(data?.error || '加载失败'); return }

		const items = data.items || []
		if (!items.length) return state('.item', 'empty', '暂无模型')

		tbody.innerHTML = items.map(m => `
			<tr data-model-id="${m.id}">
				<td>${m.name}</td>
				<td>${m.model}</td>
				<td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${m.url || '-'}</td>
				<td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${m.api_key || '-'}</td>
				<td>${m.price || '0.01'}</td>
				<td><o class="toggle${m.status == 1 ? ' active' : ''}"></o></td>
				<td>
					<a class="ico ico-edit" pop="edit" clue="编辑" data-edit="${m.id}"></a>
					<a class="ico ico-delete co-red" clue="删除" data-delete="${m.id}"></a>
				</td>
			</tr>
		`).join('')
		Uigg.$$('.item > load, .item > empty, .item > error').forEach(el => el.hidden = true)
		Uigg.mount(tbody)
	}

	// 状态切换（事件委托）
	document.addEventListener('click', async e => {
		const toggle = e.target.closest('o.toggle')
		if (!toggle) return
		const tr = toggle.closest('tr[data-model-id]')
		if (!tr) return
		const id = tr.dataset.modelId
		const status = toggle.getData() ? 1 : 0
		const data = await api(`/admin/models/${id}/status`, { method: 'POST', body: JSON.stringify({ status }) })
		if (data?.ok) {
			Uigg.tip(status ? '已开启' : '已关闭')
		} else {
			toggle.classList.toggle('active')
			Uigg.tip(data?.error || '操作失败')
		}
	})

	loadModels()
}
