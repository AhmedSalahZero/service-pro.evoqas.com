<template>
  <AuthenticatedLayout>
    <div class="max-w-7xl mx-auto px-4 py-8" :class="{ 'fv-ro-create': !can('create'), 'fv-ro-edit': !can('edit'), 'fv-ro-delete': !can('delete') }">

      <!-- ══ PAGE HEADER ══ -->
      <div class="flex items-center justify-between mb-8">
        <div>
          <nav class="flex items-center gap-2 text-xs mb-2">
            <span class="fv-text-muted">Settings</span>
            <span class="fv-text-muted opacity-40">/</span>
            <span style="color: var(--fv-gold); font-weight:600;">Company Settings</span>
          </nav>
          <h1 class="text-2xl font-bold fv-text-primary">Company Settings</h1>
          <p class="fv-text-label text-sm mt-1">{{ company.trade_name || company.legal_name }}</p>
        </div>
      </div>

      <!-- ══ FLASH ══ -->
      <div v-if="$page.props.flash?.success"
        class="mb-6 px-4 py-3 rounded-lg text-sm"
        style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); color:var(--zv-green, #34d399);">
        {{ $page.props.flash.success }}
      </div>

      <!-- ══ TAB NAVIGATION ══ -->
      <div class="flex gap-1 mb-6 p-1 rounded-xl overflow-x-auto" style="background:rgba(11,34,64,0.6); border:1px solid var(--fv-border);">
        <button v-for="tab in tabs" :key="tab.key"
          @click="activeTab = tab.key"
          :class="['px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all', activeTab === tab.key ? 'tab-active' : 'tab-inactive']">
          {{ tab.label }}
        </button>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: CUSTOMERS  (first tab)
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'customers'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Customers</h2>
          <p class="fv-text-label text-sm mt-1">
            Manage your customer list. Add customers manually or import them directly from your Sales Analysis data.
          </p>
        </div>

        <!-- Action bar -->
        <div class="flex flex-wrap items-center gap-3 mb-5">
          <button @click="startAddCustomer" class="fv-write btn-sm btn-teal flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Add Customer
          </button>
          <button @click="importCustomersFromSales" :disabled="importingCustomers" class="fv-write btn-sm btn-outline flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
            </svg>
            {{ importingCustomers ? 'Importing…' : 'Import from Sales Data' }}
          </button>
          <span v-if="importResult" class="text-sm" :style="importResult.count > 0 ? 'color:var(--zv-green, #34d399);' : 'color:var(--fv-text-label);'">
            {{ importResult.count > 0 ? `✓ ${importResult.count} new customer(s) imported` : 'No new customers found' }}
          </span>
        </div>

        <!-- Add customer form -->
        <div v-if="addingCustomer" class="fv-card mb-4">
          <h3 class="fv-text-primary font-semibold mb-4 text-sm">New Customer</h3>
          <div class="flex flex-wrap gap-3 items-end">
            <div class="flex-1 min-w-48">
              <label class="block text-xs fv-text-label mb-1">Customer Name <span style="color:var(--zv-red, #f87171);">*</span></label>
              <input v-model="newCustomer.customer_name" class="fv-input input-sm w-full rounded-lg" placeholder="e.g. Acme Corporation" />
            </div>
            <div class="flex-1 min-w-48">
              <label class="block text-xs fv-text-label mb-1">Business Sector</label>
              <input v-model="newCustomer.business_sector" class="fv-input input-sm w-full rounded-lg" placeholder="e.g. Technology" />
            </div>
            <div class="flex gap-2">
              <button @click="submitCustomer" :disabled="!newCustomer.customer_name" class="btn-sm btn-teal">Add</button>
              <button @click="addingCustomer = false" class="btn-sm btn-ghost">✕</button>
            </div>
          </div>
        </div>

        <!-- Customers table -->
        <div class="fv-card">
          <div v-if="localCustomers.length === 0" class="text-center py-12 text-sm fv-text-label">
            No customers yet. Add one manually or import from Sales Data.
          </div>
          <table v-else class="w-full text-sm">
            <thead>
              <tr class="text-xs" style="color:var(--fv-text-label); border-bottom:1px solid var(--fv-border);">
                <th class="text-left pb-2 pr-4 font-medium">Customer Name</th>
                <th class="text-left pb-2 pr-4 font-medium">Business Sector</th>
                <th class="text-center pb-2 pr-4 font-medium w-24">Source</th>
                <th class="pb-2 w-20"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="customer in localCustomers" :key="customer.id" style="border-bottom:1px solid rgba(27,53,88,0.4);">
                <!-- Customer Name -->
                <td class="py-2 pr-4">
                  <div v-if="editingCustomer === customer.id">
                    <input v-model="customerEdit.customer_name" class="fv-input input-xs w-full rounded-lg" />
                  </div>
                  <span v-else class="fv-text-primary font-medium">{{ customer.customer_name }}</span>
                </td>
                <!-- Business Sector -->
                <td class="py-2 pr-4">
                  <div v-if="editingCustomer === customer.id">
                    <input v-model="customerEdit.business_sector" class="fv-input input-xs w-full rounded-lg" placeholder="Business sector" />
                  </div>
                  <span v-else>
                    <span v-if="customer.business_sector" class="text-xs px-2 py-0.5 rounded"
                      style="background:rgba(11,34,64,0.8); color:var(--fv-text-label); border:1px solid var(--fv-border);">
                      {{ customer.business_sector }}
                    </span>
                    <span v-else class="fv-text-label text-xs">—</span>
                  </span>
                </td>
                <!-- Source badge -->
                <td class="py-2 pr-4 text-center">
                  <span class="text-xs px-2 py-0.5 rounded-full font-medium"
                    :style="customer.source === 'imported'
                      ? 'background:var(--fv-blue-dim); color:var(--zv-cyan, #48C4D8); border:1px solid var(--fv-blue-border);'
                      : 'background:rgba(186,117,23,0.12); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.3);'">
                    {{ customer.source === 'imported' ? 'Imported' : 'Manual' }}
                  </span>
                </td>
                <!-- Actions -->
                <td class="py-2">
                  <div v-if="editingCustomer === customer.id" class="flex gap-1 justify-end">
                    <button @click="saveCustomer(customer)" class="btn-xs btn-teal">✓</button>
                    <button @click="editingCustomer = null" class="btn-xs btn-ghost">✕</button>
                  </div>
                  <div v-else class="flex gap-1 justify-end">
                    <button @click="startEditCustomer(customer)" class="fv-action-btn">✎</button>
                    <button @click="removeCustomer(customer)" class="fv-action-btn fv-action-btn-danger">✕</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: COMPANY SERVICES
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'services'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Company Services</h2>
          <p class="fv-text-label text-sm mt-1">
            Define your service categories, the service items under each, and the business unit name for each item.
            Business units drive the P&amp;L breakdown in the Financial Annual Plan.
          </p>
        </div>

        <!-- Service Categories -->
        <div class="space-y-4">
          <div v-for="cat in serviceCategories" :key="cat.id" class="fv-card">
            <!-- Category header -->
            <div class="flex items-center gap-3 mb-4">
              <div class="w-2 h-2 rounded-full" style="background:var(--fv-gold);"></div>
              <div v-if="editingServiceCat === cat.id" class="flex gap-2 flex-1">
                <input v-model="serviceCatEdit.category_name" class="fv-input input-sm flex-1 rounded-lg" placeholder="Category name" />
                <button @click="saveServiceCat(cat)" class="btn-xs btn-teal">✓</button>
                <button @click="editingServiceCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <span class="fv-text-primary font-semibold flex-1">{{ cat.category_name }}</span>
                <button @click="startEditServiceCat(cat)" class="fv-action-btn">✎</button>
                <button @click="removeServiceCat(cat)" class="fv-action-btn fv-action-btn-danger">✕</button>
              </template>
            </div>

            <!-- Service Items table -->
            <div class="pl-5" style="border-left:2px solid var(--fv-border);">
              <table v-if="cat.items && cat.items.length" class="w-full text-sm mb-3">
                <thead>
                  <tr class="text-xs" style="color:var(--fv-text-label); border-bottom:1px solid var(--fv-border);">
                    <th class="text-left pb-2 pr-4 font-medium">Service Item</th>
                    <th class="text-left pb-2 pr-4 font-medium">Business Unit Name</th>
                    <th class="pb-2 w-16"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in cat.items" :key="item.id" style="border-bottom:1px solid rgba(27,53,88,0.4);">
                    <td class="py-2 pr-4">
                      <input v-if="editingServiceItem === item.id" v-model="serviceItemEdit.item_name"
                        class="fv-input input-xs w-full rounded-lg" />
                      <span v-else class="fv-text-primary text-sm">{{ item.item_name }}</span>
                    </td>
                    <td class="py-2 pr-4">
                      <input v-if="editingServiceItem === item.id" v-model="serviceItemEdit.business_unit_name"
                        class="fv-input input-xs w-full rounded-lg" placeholder="Business unit name" />
                      <span v-else>
                        <span v-if="item.business_unit_name" class="fv-tag-gold text-xs px-2 py-0.5 rounded">
                          {{ item.business_unit_name }}
                        </span>
                        <span v-else class="fv-text-label text-xs">—</span>
                      </span>
                    </td>
                    <td class="py-2">
                      <div v-if="editingServiceItem === item.id" class="flex gap-1 justify-end">
                        <button @click="saveServiceItem(item)" class="btn-xs btn-teal">✓</button>
                        <button @click="editingServiceItem = null" class="btn-xs btn-ghost">✕</button>
                      </div>
                      <div v-else class="flex gap-1 justify-end">
                        <button @click="startEditServiceItem(item)" class="fv-action-btn">✎</button>
                        <button @click="removeServiceItem(item)" class="fv-action-btn fv-action-btn-danger">✕</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>

              <!-- Add item row -->
              <div v-if="addingServiceItemToCat === cat.id" class="flex flex-wrap gap-2 mt-2 items-center">
                <input v-model="newServiceItem.item_name" class="fv-input input-xs flex-1 min-w-36 rounded-lg" placeholder="Service item name" />
                <input v-model="newServiceItem.business_unit_name" class="fv-input input-xs flex-1 min-w-36 rounded-lg" placeholder="Business unit name" />
                <button @click="submitServiceItem(cat.id)" class="btn-xs btn-teal">Add</button>
                <button @click="addingServiceItemToCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <button v-else @click="startAddServiceItem(cat.id)"
                class="fv-write text-xs mt-2 transition-colors"
                style="color:var(--fv-blue);"
                onmouseover="this.style.color='var(--fv-gold)'"
                onmouseout="this.style.color='var(--fv-blue)'">
                + Add Service Item
              </button>
            </div>
          </div>

          <!-- Add new category -->
          <div v-if="addingServiceCat" class="fv-card">
            <div class="flex gap-2">
              <input v-model="newServiceCat.category_name" class="fv-input input-sm flex-1 rounded-lg" placeholder="Service category name" />
              <button @click="submitServiceCat" class="btn-sm btn-teal">Add Category</button>
              <button @click="addingServiceCat = false" class="btn-sm btn-ghost">✕</button>
            </div>
          </div>
          <button v-else @click="addingServiceCat = true" class="fv-write btn-sm btn-outline w-full">+ Add Service Category</button>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: MANPOWER STRUCTURE
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'manpower'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Manpower Structure</h2>
          <p class="fv-text-label text-sm mt-1">Define HQ departments and the job titles within each department.</p>
        </div>

        <div class="fv-card">
          <h3 class="fv-text-primary font-semibold mb-4">Departments & Titles</h3>
          <div class="space-y-3 mb-4">
            <div v-for="dept in departments" :key="dept.id"
              class="rounded-lg p-3" style="background:rgba(11,34,64,0.5); border:1px solid var(--fv-border);">
              <div v-if="editingDept === dept.id" class="flex flex-wrap gap-2 mb-2">
                <input v-model="deptEdit.department_name" class="fv-input input-sm flex-1 min-w-36 rounded-lg" placeholder="Department name" />
                <select v-model="deptEdit.cost_center" class="fv-select input-sm rounded-lg">
                  <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                </select>
                <!-- Business Unit selector — only visible when Cost of Service is chosen -->
                <select v-if="deptEdit.cost_center === 'cost_of_service'"
                  v-model="deptEdit.business_unit_name"
                  class="fv-select input-sm rounded-lg"
                  style="min-width:10rem;">
                  <option value="">— No Business Unit —</option>
                  <option v-for="bu in businessUnits" :key="bu" :value="bu">{{ bu }}</option>
                </select>
                <button @click="saveDept(dept)" class="btn-xs btn-teal">✓</button>
                <button @click="editingDept = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <div v-else class="flex items-center gap-2 mb-2">
                <span class="fv-text-primary text-sm font-medium flex-1">{{ dept.department_name }}</span>
                <!-- BU badge — shown only when cost_of_service and a BU is set -->
                <span v-if="dept.cost_center === 'cost_of_service' && dept.business_unit_name"
                  class="text-xs px-2 py-0.5 rounded font-medium"
                  style="background:rgba(186,117,23,0.12); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.3);">
                  {{ dept.business_unit_name }}
                </span>
                <span class="badge-cc">{{ ccLabel(dept.cost_center) }}</span>
                <button @click="startEditDept(dept)" class="fv-action-btn">✎</button>
                <button @click="removeDept(dept)" class="fv-action-btn fv-action-btn-danger">✕</button>
              </div>
              <div class="pl-3 space-y-1" style="border-left:1px solid var(--fv-border);">
                <div v-for="title in dept.titles" :key="title.id" class="flex items-center gap-2">
                  <div v-if="editingTitle === title.id" class="flex gap-2 flex-1">
                    <input v-model="titleEdit.title_name" class="fv-input input-xs flex-1 rounded-lg" />
                    <select v-model="titleEdit.cost_center" class="fv-select input-xs rounded-lg">
                      <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                    </select>
                    <button @click="saveTitle(title)" class="btn-xs btn-teal">✓</button>
                    <button @click="editingTitle = null" class="btn-xs btn-ghost">✕</button>
                  </div>
                  <template v-else>
                    <span class="fv-text-label text-xs flex-1">• {{ title.title_name }}</span>
                    <span class="badge-cc-xs">{{ ccLabel(title.cost_center) }}</span>
                    <button @click="startEditTitle(title)" class="fv-action-btn" style="width:1.4rem;height:1.4rem;">✎</button>
                    <button @click="removeTitle(title)" class="fv-action-btn fv-action-btn-danger" style="width:1.4rem;height:1.4rem;">✕</button>
                  </template>
                </div>
                <div v-if="addingTitleToDept === dept.id" class="flex gap-2 mt-1">
                  <input v-model="newTitle.title_name" class="fv-input input-xs flex-1 rounded-lg" placeholder="Title name" />
                  <select v-model="newTitle.cost_center" class="fv-select input-xs rounded-lg">
                    <option value="" disabled>Cost center</option>
                    <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                  </select>
                  <button @click="submitTitle(dept.id)" class="btn-xs btn-teal">Add</button>
                  <button @click="addingTitleToDept = null" class="btn-xs btn-ghost">✕</button>
                </div>
                <button v-else @click="startAddTitle(dept.id)"
                  class="fv-write text-xs mt-1 transition-colors"
                  style="color:var(--fv-blue);"
                  onmouseover="this.style.color='var(--fv-gold)'"
                  onmouseout="this.style.color='var(--fv-blue)'">
                  + Add Title
                </button>
              </div>
            </div>
          </div>
          <div v-if="addingDept" class="flex flex-wrap gap-2">
            <input v-model="newDept.department_name" class="fv-input input-sm flex-1 min-w-36 rounded-lg" placeholder="Department name" />
            <select v-model="newDept.cost_center" class="fv-select input-sm rounded-lg">
              <option value="" disabled>Cost center</option>
              <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
            </select>
            <!-- Business Unit selector — only visible when Cost of Service is chosen -->
            <select v-if="newDept.cost_center === 'cost_of_service'"
              v-model="newDept.business_unit_name"
              class="fv-select input-sm rounded-lg"
              style="min-width:10rem;">
              <option value="">— No Business Unit —</option>
              <option v-for="bu in businessUnits" :key="bu" :value="bu">{{ bu }}</option>
            </select>
            <button @click="submitDept" class="btn-sm btn-teal">Add</button>
            <button @click="addingDept = false" class="btn-sm btn-ghost">✕</button>
          </div>
          <button v-else @click="addingDept = true" class="fv-write btn-sm btn-outline w-full mt-2">+ Add Department</button>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: COSTS & EXPENSES
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'expenses'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Costs & Expenses</h2>
          <p class="fv-text-label text-sm mt-1">
            Define expense categories and their line items. CoA code enables accounting system integration.
            Tick <span style="color:var(--zv-violet, #c084fc); font-weight:600;">Employee Expense</span> if the item appears in the employee expense projection.
          </p>
        </div>
        <div class="space-y-4">
          <div v-for="cat in expenseCategories" :key="cat.id" class="fv-card">
            <div class="flex items-center gap-3 mb-3">
              <div v-if="editingCat === cat.id" class="flex gap-2 flex-1">
                <input v-model="catEdit.category_name" class="fv-input input-sm flex-1 rounded-lg" />
                <select v-model="catEdit.cost_center" class="fv-select input-sm rounded-lg">
                  <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
                </select>
                <button @click="saveCat(cat)" class="btn-xs btn-teal">✓</button>
                <button @click="editingCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <template v-else>
                <div class="w-2 h-2 rounded-full" style="background:var(--fv-blue);"></div>
                <span class="fv-text-primary font-semibold flex-1">{{ cat.category_name }}</span>
                <span class="badge-cc">{{ ccLabel(cat.cost_center) }}</span>
                <button @click="startEditCat(cat)" class="fv-action-btn">✎</button>
                <button @click="removeCat(cat)" class="fv-action-btn fv-action-btn-danger">✕</button>
              </template>
            </div>
            <div class="pl-5" style="border-left:2px solid var(--fv-border); margin-top:0.5rem;">
              <table v-if="cat.items.length" class="w-full text-sm mb-2">
                <thead>
                  <tr class="text-xs" style="color:var(--fv-text-label); border-bottom:1px solid var(--fv-border);">
                    <th class="text-left pb-1 pr-3 font-medium">Item Name</th>
                    <th class="text-left pb-1 pr-3 font-medium w-28">CoA Code</th>
                    <th class="text-center pb-1 pr-3 font-medium w-28">Employee<br>Expense</th>
                    <th class="pb-1 w-16"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in cat.items" :key="item.id" style="border-bottom:1px solid rgba(27,53,88,0.3);">
                    <td class="py-1.5 pr-3">
                      <input v-if="editingItem === item.id" v-model="itemEdit.item_name" class="fv-input input-xs w-full rounded-lg" />
                      <span v-else :class="['text-sm', item.is_active ? 'fv-text-primary' : 'fv-text-label line-through']">{{ item.item_name }}</span>
                    </td>
                    <td class="py-1.5 pr-3">
                      <input v-if="editingItem === item.id" v-model="itemEdit.coa_code" class="fv-input input-xs w-full rounded-lg" placeholder="CoA code" />
                      <span v-else-if="item.coa_code" class="text-xs font-mono px-2 py-0.5 rounded" style="background:rgba(11,34,64,0.8); color:var(--fv-text-label);">{{ item.coa_code }}</span>
                    </td>
                    <td class="py-1.5 pr-3 text-center">
                      <input v-if="editingItem === item.id"
                        type="checkbox" v-model="itemEdit.is_employee_expense"
                        class="w-4 h-4 cursor-pointer" style="accent-color:#a855f7;" />
                      <span v-else>
                        <span v-if="item.is_employee_expense" class="text-xs px-2 py-0.5 rounded-full font-semibold"
                          style="background:rgba(168,85,247,0.15); color:var(--zv-violet, #c084fc);">✓</span>
                        <span v-else class="text-xs" style="color:var(--fv-border);">—</span>
                      </span>
                    </td>
                    <td class="py-1.5">
                      <div v-if="editingItem === item.id" class="flex gap-1 justify-end">
                        <button @click="saveItem(item)" class="btn-xs btn-teal">✓</button>
                        <button @click="editingItem = null" class="btn-xs btn-ghost">✕</button>
                      </div>
                      <div v-else class="flex gap-1 justify-end">
                        <button @click="startEditItem(item)" class="fv-action-btn" style="width:1.4rem;height:1.4rem;">✎</button>
                        <button @click="removeItem(item)" class="fv-action-btn fv-action-btn-danger" style="width:1.4rem;height:1.4rem;">✕</button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
              <div v-if="addingItemToCat === cat.id" class="flex flex-wrap gap-2 mt-2 items-center">
                <input v-model="newItem.item_name" class="fv-input input-xs flex-1 min-w-40 rounded-lg" placeholder="Expense item name" />
                <input v-model="newItem.coa_code" class="fv-input input-xs w-28 rounded-lg" placeholder="CoA code (optional)" />
                <label class="flex items-center gap-1 text-xs fv-text-label cursor-pointer">
                  <input type="checkbox" v-model="newItem.is_employee_expense" class="w-3 h-3" style="accent-color:#a855f7;" />
                  Emp. Expense
                </label>
                <button @click="submitItem(cat.id)" class="btn-xs btn-teal">Add</button>
                <button @click="addingItemToCat = null" class="btn-xs btn-ghost">✕</button>
              </div>
              <button v-else @click="startAddItem(cat.id)"
                class="fv-write text-xs mt-2 transition-colors"
                style="color:var(--fv-blue);"
                onmouseover="this.style.color='var(--fv-gold)'"
                onmouseout="this.style.color='var(--fv-blue)'">
                + Add Expense Item
              </button>
            </div>
          </div>
          <div v-if="addingCat" class="fv-card">
            <div class="flex flex-wrap gap-2">
              <input v-model="newCat.category_name" class="fv-input input-sm flex-1 rounded-lg" placeholder="Category name" />
              <select v-model="newCat.cost_center" class="fv-select input-sm rounded-lg">
                <option value="" disabled>Cost center</option>
                <option v-for="cc in costCenters" :key="cc.value" :value="cc.value">{{ cc.label }}</option>
              </select>
              <button @click="submitCat" class="btn-sm btn-teal">Add Category</button>
              <button @click="addingCat = false" class="btn-sm btn-ghost">✕</button>
            </div>
          </div>
          <button v-else @click="addingCat = true" class="fv-write btn-sm btn-outline w-full">+ Add Expense Category</button>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: FIXED ASSETS
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'fixed-assets'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Fixed Assets Settings</h2>
          <p class="fv-text-label text-sm mt-1">
            All assets are General by default. Tick
            <span style="color:var(--zv-violet, #c084fc); font-weight:600;">Employee Asset</span>
            if it appears in the employee fixed assets projection.
          </p>
        </div>
        <div class="fv-card">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-xs" style="color:var(--fv-text-label); border-bottom:1px solid var(--fv-border);">
                <th class="text-left pb-2 pr-4 font-medium">Asset Name</th>
                <th class="text-center pb-2 pr-4 font-medium">Employee Asset</th>
                <th class="text-left pb-2 pr-4 font-medium">Status</th>
                <th class="pb-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="asset in fixedAssets" :key="asset.id" style="border-bottom:1px solid rgba(27,53,88,0.4);">
                <td class="py-2 pr-4">
                  <input v-if="editingAsset === asset.id" v-model="assetEdit.asset_name" class="fv-input input-xs w-full rounded-lg" />
                  <span v-else class="fv-text-primary">{{ asset.asset_name }}</span>
                </td>
                <td class="py-2 pr-4 text-center">
                  <input v-if="editingAsset === asset.id"
                    type="checkbox" v-model="assetEdit.is_employee_asset"
                    class="w-4 h-4 cursor-pointer" style="accent-color:#a855f7;" />
                  <span v-else>
                    <span v-if="asset.is_employee_asset" class="text-xs px-2 py-0.5 rounded-full font-semibold"
                      style="background:rgba(168,85,247,0.15); color:var(--zv-violet, #c084fc);">✓</span>
                    <span v-else class="text-xs" style="color:var(--fv-border);">—</span>
                  </span>
                </td>
                <td class="py-2 pr-4">
                  <span :style="asset.is_active ? 'color:var(--zv-green, #34d399);' : 'color:var(--fv-text-label);'">
                    {{ asset.is_active ? 'Active' : 'Inactive' }}
                  </span>
                </td>
                <td class="py-2">
                  <div v-if="editingAsset === asset.id" class="flex gap-1 justify-end">
                    <button @click="saveAsset(asset)" class="btn-xs btn-teal">✓</button>
                    <button @click="editingAsset = null" class="btn-xs btn-ghost">✕</button>
                  </div>
                  <div v-else class="flex gap-1 justify-end">
                    <button @click="startEditAsset(asset)" class="fv-action-btn">✎</button>
                    <button @click="removeAsset(asset)" class="fv-action-btn fv-action-btn-danger">✕</button>
                  </div>
                </td>
              </tr>
              <tr v-if="addingAsset">
                <td class="py-2 pr-4">
                  <input v-model="newAsset.asset_name" class="fv-input input-xs w-full rounded-lg" placeholder="Asset name" />
                </td>
                <td class="py-2 pr-4 text-center">
                  <input type="checkbox" v-model="newAsset.is_employee_asset" class="w-4 h-4 cursor-pointer" style="accent-color:#a855f7;" />
                </td>
                <td></td>
                <td class="py-2">
                  <div class="flex gap-1 justify-end">
                    <button @click="submitAsset" class="btn-xs btn-teal">Add</button>
                    <button @click="addingAsset = false" class="btn-xs btn-ghost">✕</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          <button v-if="!addingAsset" @click="addingAsset = true" class="fv-write btn-sm btn-outline mt-4 w-full">+ Add Fixed Asset</button>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════
           TAB: CUSTOMER APPRAISAL FACTORS
      ══════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'credit-rating'">
        <div class="mb-6">
          <h2 class="text-lg font-bold fv-text-primary">Customer Appraisal Factors</h2>
          <p class="fv-text-label text-sm mt-1">
            Configure the 20 scoring criteria used to assess customer appraisal.
            Set the weight of each criterion and customise the scoring options. All active weights must sum to 100%.
          </p>
        </div>

        <!-- Weight total indicator -->
        <div class="fv-card mb-5">
          <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
              <div class="flex items-center gap-3">
                <span class="text-sm fv-text-label">Total Weight:</span>
                <span class="text-xl font-bold" :style="criteriaWeightTotalOk ? 'color:var(--zv-green, #34d399);' : 'color:var(--zv-amber, #fbbf24);'">
                  {{ criteriaWeightTotal.toFixed(1) }}%
                </span>
                <span v-if="criteriaWeightTotalOk" class="text-xs px-2 py-0.5 rounded-full font-medium"
                  style="background:rgba(16,185,129,0.1); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.25);">
                  ✓ Balanced
                </span>
                <span v-else class="text-xs px-2 py-0.5 rounded-full font-medium"
                  style="background:rgba(251,191,36,0.1); color:var(--zv-amber, #fbbf24); border:1px solid rgba(251,191,36,0.25);">
                  Must equal 100%
                </span>
              </div>
              <p class="text-xs fv-text-label mt-1">Adjust the weight sliders below so the total reaches exactly 100%.</p>
            </div>
            <div class="flex gap-2">
              <button @click="distributeWeightsEvenly" class="fv-write btn-sm btn-ghost">Distribute Evenly</button>
              <button @click="saveCriteriaSettings" :disabled="savingCriteria || !criteriaWeightTotalOk" class="fv-write btn-sm btn-teal">
                <span v-if="criteriaSaved" style="color:var(--zv-green, #34d399);">✓ Saved</span>
                <span v-else>{{ savingCriteria ? 'Saving…' : 'Save Settings' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Criteria cards -->
        <div class="space-y-4">
          <div v-for="criterion in localCriteria" :key="criterion.criterion_key" class="fv-card">

            <!-- Criterion header -->
            <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
              <div class="flex items-center gap-3 flex-1">
                <div class="w-2 h-2 rounded-full flex-shrink-0"
                  :style="criterion.is_active ? 'background:var(--fv-gold);' : 'background:var(--fv-border);'">
                </div>
                <div>
                  <div class="fv-text-primary font-semibold text-sm">{{ criterion.criterion_label }}</div>
                  <div class="text-xs mt-0.5">
                    <span class="px-2 py-0.5 rounded-full"
                      :style="criterion.criterion_type === 'qualitative'
                        ? 'background:var(--fv-blue-dim); color:var(--zv-cyan, #48C4D8); border:1px solid var(--fv-blue-border);'
                        : 'background:rgba(186,117,23,0.12); color:var(--fv-gold); border:1px solid rgba(186,117,23,0.3);'">
                      {{ criterion.criterion_type === 'qualitative' ? 'Qualitative' : 'Quantitative' }}
                    </span>
                  </div>
                </div>
              </div>

              <!-- Weight + Active toggle -->
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-2">
                  <label class="text-xs fv-text-label">Weight:</label>
                  <input v-model.number="criterion.weight"
                    type="number" step="0.5" min="0" max="100"
                    class="fv-input input-xs w-20 rounded-lg text-center" />
                  <span class="text-xs fv-text-label">%</span>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                  <input type="checkbox" v-model="criterion.is_active" class="w-4 h-4" style="accent-color:var(--fv-blue);" />
                  <span class="text-xs fv-text-label">Active</span>
                </label>
              </div>
            </div>

            <!-- Weight bar -->
            <div class="w-full rounded-full h-1 mb-4" style="background:var(--fv-border);">
              <div class="h-1 rounded-full transition-all"
                :style="{ width: Math.min(criterion.weight || 0, 100) + '%', background: criterion.is_active ? 'var(--fv-blue)' : 'var(--fv-border)' }"/>
            </div>

            <!-- Qualitative options -->
            <div v-if="criterion.criterion_type === 'qualitative' && criterion.options">
              <div class="text-xs fv-text-label mb-2 font-medium">Scoring Options</div>
              <div class="grid grid-cols-1 gap-2">
                <div v-for="(option, idx) in criterion.options" :key="idx"
                  class="flex items-center gap-3 px-3 py-2 rounded-lg"
                  style="background:rgba(11,34,64,0.5); border:1px solid var(--fv-border);">
                  <span class="fv-text-primary text-sm flex-1">{{ option.label }}</span>
                  <div class="flex items-center gap-2">
                    <label class="text-xs fv-text-label">Score:</label>
                    <input v-model.number="option.score"
                      type="number" step="5" min="0" max="100"
                      class="fv-input input-xs w-16 rounded-lg text-center" />
                    <span class="text-xs fv-text-label">/100</span>
                  </div>
                  <!-- Mini score bar -->
                  <div class="w-16 rounded-full h-1.5" style="background:var(--fv-border);">
                    <div class="h-1.5 rounded-full transition-all"
                      :style="{ width: (option.score || 0) + '%', background: scoreBarColor(option.score) }"/>
                  </div>
                </div>
              </div>
            </div>

            <!-- Quantitative threshold (sales_contribution only) -->
            <div v-if="criterion.criterion_type === 'quantitative'">
              <div class="text-xs fv-text-label mb-2 font-medium">Pass Threshold</div>
              <div class="flex flex-wrap items-center gap-3 px-3 py-2 rounded-lg"
                style="background:rgba(11,34,64,0.5); border:1px solid var(--fv-border);">
                <span class="fv-text-label text-xs">Customer contribution is</span>
                <select v-model="criterion.threshold_operator" class="fv-select input-xs rounded-lg w-28">
                  <option value="gte">≥ at least</option>
                  <option value="lte">≤ at most</option>
                </select>
                <input v-model.number="criterion.threshold_value"
                  type="number" step="0.5" min="0"
                  class="fv-input input-xs w-20 rounded-lg text-center" />
                <span class="fv-text-label text-xs">{{ criterion.unit || '%' }} of total sales</span>
                <span class="text-xs px-2 py-0.5 rounded-full ml-auto"
                  style="background:rgba(16,185,129,0.1); color:var(--zv-green, #34d399); border:1px solid rgba(16,185,129,0.2);">
                  Pass = full weight earned
                </span>
              </div>
            </div>

          </div>
        </div>

        <!-- Rating scale reference -->
        <div class="fv-card mt-6">
          <h3 class="fv-text-primary font-semibold text-sm mb-3">Rating Scale Reference</h3>
          <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
            <div v-for="rating in ratingScale" :key="rating.label"
              class="text-center px-3 py-2 rounded-lg"
              :style="`background:${rating.bg}; border:1px solid ${rating.border};`">
              <div class="text-xs font-bold" :style="`color:${rating.color};`">{{ rating.label }}</div>
              <div class="text-xs fv-text-label mt-0.5">{{ rating.range }}</div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

// What this user's role may do on Settings (null permissions = Company Admin: everything)
const perms = computed(() => usePage().props.auth?.permissions ?? null)
const can = (action) => perms.value === null || !!perms.value?.settings?.[action]

const props = defineProps({
  company:              Object,
  customers:            { type: Array,  default: () => [] },
  serviceCategories:    { type: Array,  default: () => [] },
  departments:          { type: Array,  default: () => [] },
  expenseCategories:    { type: Array,  default: () => [] },
  fixedAssets:          { type: Array,  default: () => [] },
  costCenters:          { type: Array,  default: () => [] },
  businessUnits:        { type: Array,  default: () => [] },  // distinct BU names from service items
  creditCriteria:       { type: Array,  default: () => [] },  // from customer_credit_criteria_settings
})

// ── Tabs ──────────────────────────────────────────────────────────────
const tabs = [
  { key: 'customers',    label: 'Customers' },
  { key: 'services',     label: 'Company Services' },
  { key: 'manpower',     label: 'Manpower Structure' },
  { key: 'expenses',     label: 'Costs & Expenses' },
  { key: 'fixed-assets', label: 'Fixed Assets' },
  { key: 'credit-rating',label: 'Customer Appraisal Factors' },
]
const activeTab = ref('customers')

// ── Helpers ───────────────────────────────────────────────────────────
const ccLabel = (val) => ({
  cost_of_service: 'Cost of Service',
  opex: 'OPEX',
  sales_marketing: 'Sales & Mktg',
  admin_general: 'Admin & Gen',
}[val] || val)

const cid = props.company.id
// router.delete takes (url, options) — no data argument — so it needs its own call shape
const go  = (method, url, data = {}) => method === 'delete'
  ? router.delete(url, { preserveScroll: true })
  : router[method](url, data, { preserveScroll: true })

// ══ CUSTOMERS ═════════════════════════════════════════════════════════
const localCustomers   = ref(props.customers.map(c => ({ ...c })))
const addingCustomer   = ref(false)
const newCustomer      = reactive({ customer_name: '', business_sector: '' })
const editingCustomer  = ref(null)
const customerEdit     = reactive({ customer_name: '', business_sector: '' })
const importingCustomers = ref(false)
const importResult       = ref(null)

const startAddCustomer   = () => { addingCustomer.value = true; newCustomer.customer_name = ''; newCustomer.business_sector = '' }
const startEditCustomer  = (c) => { editingCustomer.value = c.id; customerEdit.customer_name = c.customer_name; customerEdit.business_sector = c.business_sector || '' }

const submitCustomer = () => {
  if (!newCustomer.customer_name) return
  router.post(route('company.settings.customers.store', cid), { ...newCustomer }, {
    preserveScroll: true,
    onSuccess: () => { addingCustomer.value = false; newCustomer.customer_name = ''; newCustomer.business_sector = '' },
  })
}

const saveCustomer = (c) => {
  router.put(route('company.settings.customers.update', [cid, c.id]), { ...customerEdit }, {
    preserveScroll: true,
    onSuccess: () => { editingCustomer.value = null },
  })
}

const removeCustomer = (c) => go('delete', route('company.settings.customers.destroy', [cid, c.id]))

const importCustomersFromSales = () => {
  importingCustomers.value = true
  importResult.value = null
  router.post(route('company.settings.customers.import', cid), {}, {
    preserveScroll: true,
    onSuccess: (page) => {
      importResult.value = { count: page.props.flash?.importCount ?? 0 }
    },
    onFinish: () => { importingCustomers.value = false },
  })
}

// ══ COMPANY SERVICES ══════════════════════════════════════════════════
const addingServiceCat    = ref(false)
const newServiceCat       = reactive({ category_name: '' })
const editingServiceCat   = ref(null)
const serviceCatEdit      = reactive({ category_name: '' })
const submitServiceCat    = () => { go('post', route('company.settings.service-categories.store', cid), { ...newServiceCat }); newServiceCat.category_name = ''; addingServiceCat.value = false }
const startEditServiceCat = (c) => { editingServiceCat.value = c.id; serviceCatEdit.category_name = c.category_name }
const saveServiceCat      = (c) => { go('put', route('company.settings.service-categories.update', [cid, c.id]), { ...serviceCatEdit }); editingServiceCat.value = null }
const removeServiceCat    = (c) => go('delete', route('company.settings.service-categories.destroy', [cid, c.id]))

const addingServiceItemToCat = ref(null)
const newServiceItem         = reactive({ item_name: '', business_unit_name: '' })
const editingServiceItem     = ref(null)
const serviceItemEdit        = reactive({ item_name: '', business_unit_name: '' })
const startAddServiceItem  = (catId) => { addingServiceItemToCat.value = catId; newServiceItem.item_name = ''; newServiceItem.business_unit_name = '' }
const submitServiceItem    = (catId) => { go('post', route('company.settings.service-items.store', [cid, catId]), { ...newServiceItem }); addingServiceItemToCat.value = null }
const startEditServiceItem = (i) => { editingServiceItem.value = i.id; serviceItemEdit.item_name = i.item_name; serviceItemEdit.business_unit_name = i.business_unit_name || '' }
const saveServiceItem      = (i) => { go('put', route('company.settings.service-items.update', [cid, i.id]), { ...serviceItemEdit }); editingServiceItem.value = null }
const removeServiceItem    = (i) => go('delete', route('company.settings.service-items.destroy', [cid, i.id]))

// ══ MANPOWER STRUCTURE ════════════════════════════════════════════════
const addingDept  = ref(false)
const newDept     = reactive({ department_name: '', cost_center: '', business_unit_name: '' })
const editingDept = ref(null)
const deptEdit    = reactive({ department_name: '', cost_center: '', business_unit_name: '' })
const submitDept    = () => { go('post', route('company.settings.departments.store', cid), { ...newDept }); newDept.department_name = ''; newDept.cost_center = ''; newDept.business_unit_name = ''; addingDept.value = false }
const startEditDept = (d) => { editingDept.value = d.id; deptEdit.department_name = d.department_name; deptEdit.cost_center = d.cost_center; deptEdit.business_unit_name = d.business_unit_name || '' }
const saveDept      = (d) => { go('put', route('company.settings.departments.update', [cid, d.id]), { ...deptEdit }); editingDept.value = null }
const removeDept    = (d) => go('delete', route('company.settings.departments.destroy', [cid, d.id]))

const addingTitleToDept = ref(null)
const newTitle          = reactive({ title_name: '', cost_center: '' })
const editingTitle      = ref(null)
const titleEdit         = reactive({ title_name: '', cost_center: '' })
const startAddTitle  = (deptId) => { addingTitleToDept.value = deptId; newTitle.title_name = ''; newTitle.cost_center = '' }
const submitTitle    = (deptId) => { go('post', route('company.settings.titles.store', cid), { title_name: newTitle.title_name, cost_center: newTitle.cost_center, manpower_department_id: deptId, is_branch_title: false }); addingTitleToDept.value = null }
const startEditTitle = (t) => { editingTitle.value = t.id; titleEdit.title_name = t.title_name; titleEdit.cost_center = t.cost_center }
const saveTitle      = (t) => { go('put', route('company.settings.titles.update', [cid, t.id]), { ...titleEdit }); editingTitle.value = null }
const removeTitle    = (t) => go('delete', route('company.settings.titles.destroy', [cid, t.id]))

// ══ COSTS & EXPENSES ══════════════════════════════════════════════════
const addingCat  = ref(false)
const newCat     = reactive({ category_name: '', cost_center: '' })
const editingCat = ref(null)
const catEdit    = reactive({ category_name: '', cost_center: '' })
const submitCat    = () => { go('post', route('company.settings.expense-categories.store', cid), { ...newCat }); addingCat.value = false }
const startEditCat = (c) => { editingCat.value = c.id; catEdit.category_name = c.category_name; catEdit.cost_center = c.cost_center }
const saveCat      = (c) => { go('put', route('company.settings.expense-categories.update', [cid, c.id]), { ...catEdit }); editingCat.value = null }
const removeCat    = (c) => go('delete', route('company.settings.expense-categories.destroy', [cid, c.id]))

const addingItemToCat = ref(null)
const newItem         = reactive({ item_name: '', coa_code: '', is_employee_expense: false })
const editingItem     = ref(null)
const itemEdit        = reactive({ item_name: '', coa_code: '', is_employee_expense: false })
const startAddItem  = (catId) => { addingItemToCat.value = catId; newItem.item_name = ''; newItem.coa_code = ''; newItem.is_employee_expense = false }
const submitItem    = (catId) => { go('post', route('company.settings.expense-items.store', [cid, catId]), { ...newItem }); addingItemToCat.value = null }
const startEditItem = (i) => { editingItem.value = i.id; itemEdit.item_name = i.item_name; itemEdit.coa_code = i.coa_code || ''; itemEdit.is_employee_expense = !!i.is_employee_expense }
const saveItem      = (i) => { go('put', route('company.settings.expense-items.update', [cid, i.id]), { ...itemEdit }); editingItem.value = null }
const removeItem    = (i) => go('delete', route('company.settings.expense-items.destroy', [cid, i.id]))

// ══ FIXED ASSETS ══════════════════════════════════════════════════════
const addingAsset  = ref(false)
const newAsset     = reactive({ asset_name: '', is_employee_asset: false })
const editingAsset = ref(null)
const assetEdit    = reactive({ asset_name: '', is_employee_asset: false })
const submitAsset    = () => { go('post', route('company.settings.fixed-assets.store', cid), { ...newAsset }); addingAsset.value = false }
const startEditAsset = (a) => { editingAsset.value = a.id; assetEdit.asset_name = a.asset_name; assetEdit.is_employee_asset = !!a.is_employee_asset }
const saveAsset      = (a) => { go('put', route('company.settings.fixed-assets.update', [cid, a.id]), { ...assetEdit }); editingAsset.value = null }
const removeAsset    = (a) => go('delete', route('company.settings.fixed-assets.destroy', [cid, a.id]))

// ══ CUSTOMER CREDIT RATING CRITERIA ═══════════════════════════════════

// Deep-clone criteria from props so we can edit locally before saving
const localCriteria = ref(
  props.creditCriteria.length
    ? props.creditCriteria.map(c => ({
        ...c,
        options: c.options ? c.options.map(o => ({ ...o })) : null,
      }))
    : [
        // Defaults shown if controller hasn't seeded yet
        { criterion_key: 'sector_player',       criterion_label: 'Main Player in Sector',                       criterion_type: 'qualitative',  weight: 7, is_active: true, options: [{ label: 'Yes', score: 100 }, { label: 'Partially', score: 50 }, { label: 'No', score: 0 }] },
        { criterion_key: 'strategic_value',     criterion_label: 'Strategic Value to Company',                  criterion_type: 'qualitative',  weight: 7, is_active: true, options: [{ label: 'Yes', score: 100 }, { label: 'No', score: 0 }] },
        { criterion_key: 'years_in_market',     criterion_label: 'Years Customer Has Been in the Market',       criterion_type: 'qualitative',  weight: 5, is_active: true, options: [{ label: 'More than 20 years', score: 100 }, { label: '10 – 20 years', score: 75 }, { label: '5 – 10 years', score: 50 }, { label: 'Less than 5 years', score: 25 }] },
        { criterion_key: 'company_type',        criterion_label: 'Company Type',                                criterion_type: 'qualitative',  weight: 5, is_active: true, options: [{ label: 'Multinational', score: 100 }, { label: 'Regional', score: 65 }, { label: 'Local', score: 30 }] },
        { criterion_key: 'payment_behavior',    criterion_label: 'Payment Behavior',                            criterion_type: 'qualitative',  weight: 10, is_active: true, options: [{ label: 'Fully Compliant', score: 100 }, { label: 'Minor Delays', score: 70 }, { label: 'Frequent Delays', score: 30 }, { label: 'Non-Compliant', score: 0 }] },
        { criterion_key: 'sales_contribution',  criterion_label: 'Sales Contribution to Company Total Sales',   criterion_type: 'quantitative', weight: 5, is_active: true, threshold_operator: 'gte', threshold_value: 10, unit: '%', options: null },
        { criterion_key: 'years_with_customer', criterion_label: 'Years Company Has Dealt with This Customer',  criterion_type: 'qualitative',  weight: 5, is_active: true, options: [{ label: 'More than 5 years', score: 100 }, { label: '3 – 5 years', score: 75 }, { label: '1 – 3 years', score: 50 }, { label: 'Less than 1 year', score: 25 }] },
        { criterion_key: 'contract_formality',  criterion_label: 'Contract Formality',                         criterion_type: 'qualitative',  weight: 2,  is_active: true, options: [{ label: 'Always Contracted', score: 100 }, { label: 'Mixed', score: 50 }, { label: 'Rarely Contracted', score: 0 }] },
        // ── 12 new criteria from Customer Appraisal Sheet ──────────────
        { criterion_key: 'employees_number',    criterion_label: "Customer's Employees Number",                 criterion_type: 'qualitative',  weight: 3,  is_active: true, options: [{ label: '50 – 250', score: 20 }, { label: '251 – 500', score: 40 }, { label: '501 – 1,000', score: 60 }, { label: '1,001 – 2,000', score: 80 }, { label: '>2,000', score: 100 }] },
        { criterion_key: 'relationship_history', criterion_label: 'Relationship History',                       criterion_type: 'qualitative',  weight: 4,  is_active: true, options: [{ label: 'New', score: 0 }, { label: '1 Year', score: 25 }, { label: '2 Years', score: 50 }, { label: '3 Years', score: 75 }, { label: 'More Than 3 Years', score: 100 }] },
        { criterion_key: 'trouble_maker',       criterion_label: 'Trouble Maker',                               criterion_type: 'qualitative',  weight: 3,  is_active: true, options: [{ label: 'YES', score: 0 }, { label: 'NO', score: 100 }] },
        { criterion_key: 'repeat_frequency',    criterion_label: 'Repeat & Frequency Status',                   criterion_type: 'qualitative',  weight: 4,  is_active: true, options: [{ label: 'Dead', score: 0 }, { label: 'Stop', score: 25 }, { label: 'Repeat / Stop', score: 50 }, { label: 'Repeat', score: 75 }, { label: 'Active', score: 100 }] },
        { criterion_key: 'growth_potential',    criterion_label: 'Customer Growth Potential',                   criterion_type: 'qualitative',  weight: 4,  is_active: true, options: [{ label: 'Low', score: 33 }, { label: 'Average', score: 67 }, { label: 'High', score: 100 }] },
        { criterion_key: 'deal_competitors',    criterion_label: 'Deal With Competitors',                       criterion_type: 'qualitative',  weight: 3,  is_active: true, options: [{ label: 'YES', score: 0 }, { label: 'NO', score: 100 }] },
        { criterion_key: 'relationship_dm',     criterion_label: 'Relationship Nature with Decision Maker',     criterion_type: 'qualitative',  weight: 4,  is_active: true, options: [{ label: 'Odd', score: 0 }, { label: 'Official', score: 33 }, { label: 'Trusted', score: 67 }, { label: 'Friend', score: 100 }] },
        { criterion_key: 'dm_networking',       criterion_label: 'Decision Maker Networking Referral',          criterion_type: 'qualitative',  weight: 4,  is_active: true, options: [{ label: 'Low', score: 33 }, { label: 'Average', score: 67 }, { label: 'High', score: 100 }] },
        { criterion_key: 'rd_source',           criterion_label: 'The Customer Is a Source for R&D Ideas',      criterion_type: 'qualitative',  weight: 2,  is_active: true, options: [{ label: 'NO', score: 0 }, { label: 'YES', score: 100 }] },
        { criterion_key: 'revenue_contribution', criterion_label: 'Revenues Contribution Rate (concentration risk)', criterion_type: 'qualitative', weight: 8, is_active: true, options: [{ label: '30%+ → Critical concentration', score: 0 }, { label: '16–30% → High dependence', score: 33 }, { label: '6–15% → Moderate risk', score: 67 }, { label: '0–5% → Low risk', score: 100 }] },
        { criterion_key: 'selling_prices',      criterion_label: "Customer's Applied Selling Prices",           criterion_type: 'qualitative',  weight: 8,  is_active: true, options: [{ label: 'Low', score: 33 }, { label: 'Average', score: 67 }, { label: 'High', score: 100 }] },
        { criterion_key: 'gross_profit_margins', criterion_label: "Customer's Gross Profit Margins",            criterion_type: 'qualitative',  weight: 7,  is_active: true, options: [{ label: 'Low', score: 33 }, { label: 'Average', score: 67 }, { label: 'High', score: 100 }] },
      ]
)

const savingCriteria = ref(false)
const criteriaSaved  = ref(false)

const criteriaWeightTotal   = computed(() => localCriteria.value.filter(c => c.is_active).reduce((s, c) => s + parseFloat(c.weight || 0), 0))
const criteriaWeightTotalOk = computed(() => Math.abs(criteriaWeightTotal.value - 100) < 0.5)

const distributeWeightsEvenly = () => {
  const active = localCriteria.value.filter(c => c.is_active)
  if (!active.length) return
  const even = parseFloat((100 / active.length).toFixed(2))
  localCriteria.value.forEach(c => { if (c.is_active) c.weight = even })
}

const scoreBarColor = (score) => {
  if (score >= 80) return '#34d399'
  if (score >= 50) return 'var(--fv-blue)'
  if (score >= 25) return '#fbbf24'
  return '#f87171'
}

const saveCriteriaSettings = () => {
  savingCriteria.value = true
  router.post(route('company.settings.customer-credit.criteria', cid), { criteria: localCriteria.value }, {
    preserveScroll: true,
    onSuccess: () => { criteriaSaved.value = true; setTimeout(() => { criteriaSaved.value = false }, 2500) },
    onFinish:  () => { savingCriteria.value = false },
  })
}

// ── Rating scale reference ─────────────────────────────────────────────
const ratingScale = [
  { label: 'Excellent',   range: '80 – 100%', color: '#34d399', bg: 'rgba(16,185,129,0.08)',  border: 'rgba(16,185,129,0.2)' },
  { label: 'Good',        range: '65 – 79%',  color: '#48C4D8', bg: 'rgba(20,144,168,0.08)',  border: 'rgba(20,144,168,0.25)' },
  { label: 'Acceptable',  range: '50 – 64%',  color: '#fbbf24', bg: 'rgba(251,191,36,0.08)',  border: 'rgba(251,191,36,0.2)' },
  { label: 'Marginal',    range: '35 – 49%',  color: '#f97316', bg: 'rgba(249,115,22,0.08)',  border: 'rgba(249,115,22,0.2)' },
  { label: 'High Risk',   range: '0 – 34%',   color: '#f87171', bg: 'rgba(248,113,113,0.08)', border: 'rgba(248,113,113,0.2)' },
]
</script>

<style scoped>
/* ── Tab States ──────────────────────────────────────────────────── */
.tab-active {
  background: var(--fv-blue);
  color: #fff;
  box-shadow: 0 2px 8px rgba(20,144,168,0.3);
}
.tab-inactive {
  color: var(--fv-text-label);
}
.tab-inactive:hover {
  color: var(--fv-text-primary);
  background: var(--fv-bg-hover);
}

/* ── Inputs ──────────────────────────────────────────────────────── */
.input-sm { font-size: 0.875rem; padding: 0.375rem 0.75rem; }
.input-xs { font-size: 0.75rem;  padding: 0.25rem 0.5rem; }

/* ── Buttons ─────────────────────────────────────────────────────── */
.btn-teal {
  background: var(--fv-blue);
  color: #fff;
  border-radius: 0.5rem;
  font-weight: 500;
  transition: background 0.15s;
  cursor: pointer;
}
.btn-teal:hover    { background: var(--fv-blue-hover); }
.btn-teal:disabled { opacity: 0.5; cursor: not-allowed; }

.btn-ghost {
  background: rgba(27,53,88,0.5);
  color: var(--fv-text-label);
  border-radius: 0.5rem;
  font-weight: 500;
  transition: background 0.15s;
  cursor: pointer;
}
.btn-ghost:hover { background: var(--fv-border); }

.btn-outline {
  border: 1px solid var(--fv-border);
  color: var(--fv-text-label);
  border-radius: 0.5rem;
  font-weight: 500;
  transition: all 0.15s;
  cursor: pointer;
  background: transparent;
}
.btn-outline:hover {
  border-color: var(--fv-gold);
  color: var(--fv-gold);
}

.btn-sm  { padding: 0.375rem 0.75rem; font-size: 0.875rem; }
.btn-xs  { padding: 0.25rem 0.5rem;   font-size: 0.75rem; }

/* ── Cost Center Badge ───────────────────────────────────────────── */
.badge-cc {
  font-size: 0.65rem;
  padding: 0.15rem 0.5rem;
  border-radius: 9999px;
  background: var(--fv-blue-dim);
  color: var(--zv-cyan, #48C4D8);
  border: 1px solid var(--fv-blue-border);
  font-weight: 600;
  white-space: nowrap;
}
.badge-cc-xs {
  font-size: 0.6rem;
  padding: 0.1rem 0.4rem;
  border-radius: 9999px;
  background: rgba(11,34,64,0.8);
  color: var(--fv-text-label);
  border: 1px solid var(--fv-border);
}
</style>

<style>
/* Read-only roles: hide the buttons they may not use (the server refuses them anyway) */
.fv-ro-create .fv-write { display: none !important; }
.fv-ro-edit .fv-action-btn:not(.fv-action-btn-danger) { display: none !important; }
.fv-ro-delete .fv-action-btn-danger { display: none !important; }
</style>
