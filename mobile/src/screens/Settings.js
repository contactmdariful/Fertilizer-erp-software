import { useRef, useState } from 'react';
import { Image, View } from 'react-native';
import { authHeaders, del, download, formData, get, loadMe, post, url } from '../api';
import { pickCsv } from '../device';
import { dateTime, latin, num } from '../lib';
import { PagedList } from '../list';
import { confirmAction, openForm, set, toast, useStore } from '../store';
import { C } from '../theme';
import { Badge, Button, Card, Empty, Input, Loading, Problem, Row, Screen, Sheet, T, Toggle, useLoad } from '../ui';
import { PartyPicker, PhotoField, Select } from '../form';

/** Run a save button: spinner on, errors shown by the api layer, spinner off. */
function useSaver() {
  const [busy, setBusy] = useState(false);
  const run = async (work) => {
    setBusy(true);
    try {
      await work();
    } catch (e) {
      if (!e.handled) throw e;
    } finally {
      setBusy(false);
    }
  };
  return [busy, run];
}

export function Shop({ navigation, route }) {
  const { app } = useStore();
  const memo = route.params?.section === 'memo';
  const [form, setForm] = useState(() => ({ shop_name: app.shop_name || '', shop_address: app.shop_address || '', shop_mobile: app.shop_mobile || '', memo_footer: app.memo_footer || '', memo_size: app.memo_size || '80' }));
  const [busy, run] = useSaver();
  const put = (key) => (v) => setForm((f) => ({ ...f, [key]: v }));
  const save = () => run(async () => {
    await post('settings/shop', form);
    set({ app: { ...app, ...form } });
    toast('সেভ হয়েছে');
    navigation.goBack();
  });
  return (
    <Screen title={memo ? 'মেমো ও প্রিন্ট' : 'দোকানের তথ্য'} navigation={navigation} footer={<Button title="সেভ করুন" busy={busy} onPress={save} />}>
      <Card style={{ gap: 10 }}>
        {memo ? (
          <>
            <Select label="মেমোর কাগজ" value={form.memo_size} onChange={put('memo_size')} options={[{ value: '58', label: '58mm থার্মাল' }, { value: '80', label: '80mm থার্মাল' }, { value: 'A4', label: 'A4' }]} />
            <Input label="মেমোর নিচের লেখা" value={form.memo_footer} onChangeText={put('memo_footer')} multiline />
          </>
        ) : (
          <>
            <Input label="দোকানের নাম" value={form.shop_name} onChangeText={put('shop_name')} />
            <Input label="দোকানের মোবাইল" value={form.shop_mobile} keyboardType="phone-pad" onChangeText={put('shop_mobile')} />
            <Input label="ঠিকানা" value={form.shop_address} onChangeText={put('shop_address')} multiline />
          </>
        )}
      </Card>
    </Screen>
  );
}

export function Targets({ navigation }) {
  const { app } = useStore();
  const [form, setForm] = useState({ sales_target: app.sales_target ? String(app.sales_target) : '', default_credit_limit: app.default_credit_limit ? String(app.default_credit_limit) : '' });
  const [busy, run] = useSaver();
  const save = () => run(async () => {
    const values = { sales_target: num(form.sales_target), default_credit_limit: num(form.default_credit_limit) };
    await post('settings/alerts', values);
    set({ app: { ...app, ...values } });
    toast('সেভ হয়েছে');
    navigation.goBack();
  });
  return (
    <Screen title="লক্ষ্য ও সতর্কতা" navigation={navigation} footer={<Button title="সেভ করুন" busy={busy} onPress={save} />}>
      <Card style={{ gap: 10 }}>
        <Input label="মাসের বিক্রি লক্ষ্য (৳)" money value={form.sales_target} onChangeText={(t) => setForm({ ...form, sales_target: latin(t) })} />
        <T size={12.5} color={C.muted}>হোম পাতায় কত শতাংশ পূরণ হলো দেখাবে। না চাইলে খালি রাখুন।</T>
        <Input label="নতুন কাস্টমারের বাকির সীমা (৳)" money value={form.default_credit_limit} onChangeText={(t) => setForm({ ...form, default_credit_limit: latin(t) })} />
        <T size={12.5} color={C.muted}>খালি মানে সীমা নেই। কারও জন্য আলাদা হলে কাস্টমারের “সম্পাদনা” থেকে বদলান।</T>
      </Card>
      <Card><T color={C.muted}>কম স্টকের সতর্কতা প্রতিটি পণ্যে আলাদা করে দেওয়া হয় (মেনু → পণ্য ও দাম)।</T></Card>
    </Screen>
  );
}

export function Warehouses({ navigation }) {
  const { data, error, reload } = useLoad(() => get('warehouses', { all: 1 }, { quiet: true }), []);
  async function edit(row) {
    const done = await openForm({
      title: row ? 'গুদাম সম্পাদনা' : 'নতুন গুদাম',
      fields: [{ key: 'name', label: 'নাম', required: true }, { key: 'address', label: 'ঠিকানা' }, { key: 'active', label: 'চালু', type: 'checkbox' }],
      model: row ? { name: row.name, address: row.address || '', active: !!row.active } : { active: true },
      submit: (m) => post(row ? `warehouses/${row.id}` : 'warehouses', m),
    });
    if (done) {
      reload();
      loadMe({ quiet: true }).catch(() => {});
    }
  }
  return (
    <Screen title="গুদাম" navigation={navigation} refresh={reload} footer={<Button icon="plus" title="নতুন গুদাম" onPress={() => edit()} />}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : data.map((w) => (
        <Row key={w.id} icon="warehouse" title={w.name} sub={w.address} note={w.active ? 'চালু' : 'বন্ধ'} noteTone={w.active ? 'green' : 'gray'} onPress={() => edit(w)} />
      ))}
    </Screen>
  );
}

const ROLES = { owner: 'মালিক', manager: 'ম্যানেজার', seller: 'বিক্রেতা' };
const DEFAULTS = { seller: ['sell', 'credit_sale'], manager: ['sell', 'credit_sale', 'price_change', 'return', 'purchase', 'stock', 'money', 'reports', 'export'] };

export function Staff({ navigation }) {
  const { app } = useStore();
  const { data, error, reload } = useLoad(() => get('staff', {}, { quiet: true }), []);
  const [secret, setSecret] = useState(null);

  async function edit(row) {
    const warehouses = await get('warehouses');
    let created;
    const done = await openForm({
      title: row ? 'স্টাফ সম্পাদনা' : 'নতুন স্টাফ',
      fields: [
        { key: 'name', label: 'নাম', required: true },
        { key: 'mobile', label: 'মোবাইল (লগইন আইডি)', type: 'tel', required: true },
        { key: 'email', label: 'ইমেইল (ঐচ্ছিক)', type: 'email' },
        { key: 'role', label: 'পদ', type: 'select', options: [{ value: 'seller', label: 'বিক্রেতা' }, { value: 'manager', label: 'ম্যানেজার' }] },
        { key: 'max_discount', label: 'প্রতি বিলে সর্বোচ্চ ছাড় (৳)', type: 'money' },
        { key: 'warehouse_ids', label: 'কোন গুদামে কাজ করবে', type: 'checks', options: warehouses.map((w) => ({ value: w.id, label: w.name })), hint: 'ম্যানেজারের কিছু না বাছলে সব গুদাম' },
        { key: 'custom', label: 'অনুমতি নিজে ঠিক করব', type: 'checkbox' },
        { key: 'permissions', label: 'অনুমতি', type: 'checks', show: (m) => m.custom, options: Object.entries(app.permissions).map(([value, label]) => ({ value, label })) },
      ],
      model: row
        ? { name: row.name, mobile: row.mobile, email: row.email || '', role: row.role, max_discount: String(row.max_discount || 0), warehouse_ids: row.assigned, custom: JSON.stringify([...row.permissions].sort()) !== JSON.stringify([...DEFAULTS[row.role]].sort()), permissions: row.permissions }
        : { role: 'seller', max_discount: '0', warehouse_ids: warehouses.slice(0, 1).map((w) => w.id), custom: false, permissions: [...DEFAULTS.seller] },
      submit: async ({ custom, permissions, ...m }) => {
        const body = { ...m, max_discount: num(m.max_discount), ...(custom ? { permissions } : {}) };
        const res = await post(row ? `staff/${row.id}` : 'staff', body);
        if (res.password) created = { name: m.name, mobile: m.mobile, password: res.password };
      },
    });
    if (done) {
      if (created) setSecret(created);
      reload();
    }
  }
  async function act(row, action, title, note) {
    if (!(await confirmAction(title, note))) return;
    const res = await post(`staff/${row.id}/${action}`);
    if (res.password) setSecret({ name: row.name, mobile: row.mobile, password: res.password });
    reload();
  }

  return (
    <Screen title="স্টাফ ও অনুমতি" navigation={navigation} refresh={reload} footer={<Button icon="account-plus-outline" title="নতুন স্টাফ" onPress={() => edit()} />}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : data.map((r) => (
        <Row key={r.id} icon="account-outline" title={r.name} sub={`${r.mobile} · ${ROLES[r.role]}${r.last_seen ? ` · শেষ ব্যবহার ${dateTime(r.last_seen)}` : ''}`} note={r.active ? 'চালু' : 'বন্ধ'} noteTone={r.active ? 'green' : 'red'}>
          {r.role !== 'owner' ? (
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
              <Button small title="সম্পাদনা" onPress={() => edit(r)} />
              <Button small kind="plain" title="পাসওয়ার্ড রিসেট" onPress={() => act(r, 'reset', 'পাসওয়ার্ড রিসেট করবেন?', `${r.name}-এর সব ডিভাইস থেকে লগআউট হবে।`)} />
              <Button small kind="plain" title="লগআউট" onPress={() => act(r, 'logout', 'সব ডিভাইস থেকে লগআউট করবেন?', r.name)} />
              {r.active
                ? <Button small kind="danger" title="বন্ধ" onPress={() => act(r, 'disable', 'অ্যাকাউন্ট বন্ধ করবেন?', `${r.name} আর লগইন করতে পারবে না। তার আগের হিসাব থাকবে।`)} />
                : <Button small kind="soft" title="চালু" onPress={() => act(r, 'enable', 'আবার চালু করবেন?', r.name)} />}
            </View>
          ) : null}
        </Row>
      ))}
      {secret ? (
        <Sheet title="অস্থায়ী পাসওয়ার্ড" onClose={() => setSecret(null)} footer={<Button title="ঠিক আছে" onPress={() => setSecret(null)} />}>
          <T>{secret.name} ({secret.mobile})-কে এটি দিন। এই পাসওয়ার্ড একবারই দেখানো হবে, প্রথম লগইনে বদলাতে হবে।</T>
          <T size={30} weight="700" selectable style={{ textAlign: 'center', letterSpacing: 3 }}>{secret.password}</T>
        </Sheet>
      ) : null}
    </Screen>
  );
}

const ACTIONS = {
  login: 'লগইন', sale_void: 'বিল বাতিল', sale_return: 'বিক্রি ফেরত', price_changed: 'দাম বদলে বিক্রি', price_change: 'কেনার সময় দাম বদল', price_list_changed: 'মূল্য তালিকা বদল',
  purchase_void: 'চালান বাতিল', purchase_return: 'কেনা ফেরত', stock_adjust: 'স্টক সমন্বয়', stock_opening: 'শুরুর স্টক', transfer_cancelled: 'স্থানান্তর বাতিল',
  payment_void: 'পেমেন্ট বাতিল', expense_void: 'খরচ বাতিল', money_move_void: 'টাকা স্থানান্তর বাতিল', day_closed: 'দিন বন্ধ', export: 'রিপোর্ট বের করা',
  staff_created: 'স্টাফ যোগ', staff_updated: 'স্টাফ বদল', staff_reset: 'পাসওয়ার্ড রিসেট', staff_disable: 'অ্যাকাউন্ট বন্ধ', staff_enable: 'অ্যাকাউন্ট চালু', staff_logout: 'জোর করে লগআউট',
  password_changed: 'পাসওয়ার্ড বদল', mobile_changed: 'নম্বর বদল', settings: 'সেটিংস বদল', backup: 'ব্যাকআপ', import: 'ইমপোর্ট',
};

export function Activity({ navigation }) {
  const [user, setUser] = useState('');
  const { data: staff } = useLoad(() => get('staff', {}, { quiet: true }), []);
  return (
    <Screen title="স্টাফের কাজের হিসাব" navigation={navigation} scroll={false}>
      <PagedList path="activity" params={{ user_id: user }} empty="কিছু নেই"
        header={<Select value={user} onChange={setUser} options={[{ value: '', label: 'সবাই' }, ...(staff || []).map((s) => ({ value: s.id, label: s.name }))]} />}
        render={(r) => (
          <Row icon="history" tone="gray" title={`${r.user || ''} · ${ACTIONS[r.action] || r.action}`} sub={[dateTime(r.created_at), r.subject, typeof r.detail === 'string' ? r.detail : ''].filter(Boolean).join(' · ')} />
        )} />
    </Screen>
  );
}

export function Profile({ navigation }) {
  const { user } = useStore();
  const forced = user.must_change_password;
  const [profile, setProfile] = useState({ name: user.name, email: user.email || '', photo: null });
  const [pass, setPass] = useState({ current: '', password: '', password_confirmation: '' });
  const [savingProfile, runProfile] = useSaver();
  const [savingPass, runPass] = useSaver();
  const { data: devices, reload } = useLoad(() => (forced ? Promise.resolve([]) : get('profile/devices', {}, { quiet: true })), [forced]);

  const saveProfile = () => runProfile(async () => {
    const res = await post('profile', formData({ name: profile.name, email: profile.email, photo: profile.photo?.file }));
    set({ user: res.user });
    setProfile((p) => ({ ...p, photo: null }));
    toast('সেভ হয়েছে');
  });
  const savePassword = () => runPass(async () => {
    const res = await post('profile/password', pass);
    set({ user: res.user });
    setPass({ current: '', password: '', password_confirmation: '' });
    toast('পাসওয়ার্ড বদলেছে');
    if (!forced) reload();
  });
  const changeMobile = () => openForm({
    title: 'মোবাইল নম্বর বদলান',
    note: 'এই নম্বর দিয়েই লগইন করবেন।',
    fields: [{ key: 'mobile', label: 'নতুন নম্বর', type: 'tel', required: true }, { key: 'password', label: 'বর্তমান পাসওয়ার্ড', type: 'password', required: true }],
    submit: async (m) => set({ user: (await post('profile/mobile', m)).user }),
  });
  const remove = async (d) => {
    if (await confirmAction('ডিভাইসটি লগআউট করবেন?', d.name)) {
      await del(`profile/devices/${d.id}`);
      reload();
    }
  };
  const put = (key) => (v) => setPass((p) => ({ ...p, [key]: v }));

  return (
    <Screen title={forced ? 'নতুন পাসওয়ার্ড দিন' : 'আমার প্রোফাইল'} navigation={forced ? null : navigation}>
      {forced ? <Card style={{ backgroundColor: C.amberSoft }}><T color={C.amber} weight="600">নিরাপত্তার জন্য আগে নিজের নতুন পাসওয়ার্ড দিন।</T></Card> : (
        <Card style={{ gap: 10 }}>
          <T size={16} weight="700">আমার তথ্য</T>
          {user.photo ? <Image source={{ uri: url('file', { path: user.photo }), headers: authHeaders() }} style={{ width: 80, height: 80, borderRadius: 40 }} /> : null}
          <Input label="নাম" value={profile.name} onChangeText={(name) => setProfile({ ...profile, name })} />
          <Input label="ইমেইল" value={profile.email} keyboardType="email-address" autoCapitalize="none" onChangeText={(email) => setProfile({ ...profile, email })} />
          <PhotoField label="ছবি" value={profile.photo} onChange={(photo) => setProfile({ ...profile, photo })} />
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <T>মোবাইল: <T weight="700">{user.mobile}</T></T>
            <Button small kind="plain" title="বদলান" onPress={changeMobile} />
          </View>
          <Button title="সেভ করুন" busy={savingProfile} onPress={saveProfile} />
        </Card>
      )}
      <Card style={{ gap: 10 }}>
        <T size={16} weight="700">পাসওয়ার্ড বদলান</T>
        <Input label={forced ? 'অস্থায়ী পাসওয়ার্ড' : 'বর্তমান পাসওয়ার্ড'} secureTextEntry autoCapitalize="none" value={pass.current} onChangeText={put('current')} />
        <Input label="নতুন পাসওয়ার্ড (8 অক্ষর বা বেশি)" secureTextEntry autoCapitalize="none" value={pass.password} onChangeText={put('password')} />
        <Input label="আবার লিখুন" secureTextEntry autoCapitalize="none" value={pass.password_confirmation} onChangeText={put('password_confirmation')} />
        <Button title="পাসওয়ার্ড বদলান" busy={savingPass} onPress={savePassword} />
      </Card>
      {!forced && devices?.length ? (
        <Card style={{ gap: 8 }}>
          <T size={16} weight="700">লগইন থাকা ডিভাইস</T>
          {devices.map((d) => (
            <View key={d.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <View style={{ flex: 1 }}><T>{d.name}</T><T size={12} color={C.muted}>{d.last_used_at ? dateTime(d.last_used_at) : ''}</T></View>
              {d.current ? <Badge tone="green" text="এই ডিভাইস" /> : <Button small kind="danger" title="লগআউট" onPress={() => remove(d)} />}
            </View>
          ))}
        </Card>
      ) : null}
    </Screen>
  );
}

export function Backup({ navigation }) {
  const { data, error, reload } = useLoad(() => get('backups', {}, { quiet: true }), []);
  const [busy, run] = useSaver();
  const make = () => run(async () => {
    await post('backups');
    toast('ব্যাকআপ তৈরি হয়েছে');
    reload();
  });
  const bring = (type) => run(async () => {
    const file = await pickCsv();
    if (!file) return;
    const res = await post(`import/${type}`, formData({ file }));
    toast(`${res.added} জন যোগ হয়েছে${res.skipped ? `, ${res.skipped} জন আগে থেকেই ছিল` : ''}`);
  });
  return (
    <Screen title="ব্যাকআপ ও ইমপোর্ট" navigation={navigation} refresh={reload}>
      <Card style={{ gap: 8 }}>
        <T color={C.muted}>প্রতি রাতে সার্ভারে আপনাআপনি ব্যাকআপ হয় (শেষ 14টি থাকে)। মাঝে মাঝে ডাউনলোড করে নিজের কাছে রাখুন।</T>
        <Button title="এখনই ব্যাকআপ নিন" busy={busy} onPress={make} />
      </Card>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : !data.length ? <Empty text="এখনো কোনো ব্যাকআপ নেই" /> : data.map((b) => (
        <Row key={b.name} icon="database-outline" tone="blue" title={b.name} sub={`${b.size_kb} KB`} note="ডাউনলোড" noteTone="blue" onPress={() => download(`backups/${b.name}`, b.name)} />
      ))}
      <Card style={{ gap: 8 }}>
        <T weight="700">খাতা থেকে তথ্য তোলা (CSV)</T>
        <T size={12.5} color={C.muted}>টেমপ্লেট নামিয়ে পূরণ করুন, “CSV UTF-8” হিসেবে সেভ করে আপলোড করুন।</T>
        {[['customers', 'কাস্টমার ও তাদের বকেয়া'], ['suppliers', 'সাপ্লায়ার ও তাদের পাওনা']].map(([type, label]) => (
          <View key={type} style={{ gap: 6 }}>
            <T weight="600">{label}</T>
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <Button style={{ flex: 1 }} small kind="plain" icon="download" title="টেমপ্লেট" onPress={() => download(`import/${type}`, `${type}.csv`)} />
              <Button style={{ flex: 1 }} small kind="soft" icon="upload" title="আপলোড" onPress={() => bring(type)} />
            </View>
          </View>
        ))}
      </Card>
    </Screen>
  );
}

function useSms() {
  return useLoad(() => get('settings/sms', {}, { quiet: true }), []);
}
const smsBody = (data, apiKey = '') => ({ enabled: data.enabled, sender_id: data.sender_id, api_key: apiKey, events: data.events });

export function SmsApi({ navigation }) {
  const { app } = useStore();
  const { data, error, reload, setData } = useSms();
  const [apiKey, setApiKey] = useState('');
  const [mobile, setMobile] = useState('');
  const [balance, setBalance] = useState('');
  const [busy, run] = useSaver();
  const save = () => run(async () => {
    await post('settings/sms', smsBody(data, apiKey));
    setApiKey('');
    set({ app: { ...app, sms_enabled: data.enabled } });
    toast('সেভ হয়েছে');
    reload();
  });
  const test = () => run(async () => {
    const res = await post('sms/test', { mobile: latin(mobile) });
    toast(res.ok ? 'পরীক্ষামূলক SMS গেছে' : `যায়নি: ${res.note}`, !res.ok);
  });
  return (
    <Screen title="SMS সংযোগ" sub="Bulk SMS BD" navigation={navigation}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          <Card style={{ gap: 10 }}>
            <Toggle label="SMS চালু করুন" value={data.enabled} onChange={(enabled) => setData({ ...data, enabled })} />
            <Input label="API Key" secureTextEntry autoCapitalize="none" value={apiKey} onChangeText={setApiKey} placeholder={data.api_key_hint || 'API key পেস্ট করুন'} />
            <T size={12.5} color={C.muted}>{data.api_key_hint ? `সেভ করা আছে ${data.api_key_hint}। বদলাতে চাইলে নতুনটি দিন।` : 'bulksmsbd.net অ্যাকাউন্টে পাবেন'}</T>
            <Input label="Sender ID" value={data.sender_id} maxLength={30} autoCapitalize="none" onChangeText={(sender_id) => setData({ ...data, sender_id })} />
            <Button title="সেভ করুন" busy={busy} onPress={save} />
          </Card>
          {app.sms_enabled ? (
            <Card style={{ gap: 10 }}>
              <T weight="700">পরীক্ষা</T>
              <Input placeholder="01XXXXXXXXX" keyboardType="phone-pad" value={mobile} onChangeText={setMobile} />
              <Button kind="soft" title="পরীক্ষামূলক SMS পাঠান" onPress={test} />
              <Button kind="plain" title="ব্যালান্স দেখুন" onPress={() => run(async () => setBalance(String((await get('sms/balance')).balance)))} />
              {balance ? <T weight="700">ব্যালান্স: {balance}</T> : null}
            </Card>
          ) : null}
        </>
      )}
    </Screen>
  );
}

export function SmsRules({ navigation }) {
  const { data, error, reload, setData } = useSms();
  const [busy, run] = useSaver();
  const setEvent = (key, patch) => setData({ ...data, events: { ...data.events, [key]: { ...data.events[key], ...patch } } });
  const save = () => run(async () => {
    await post('settings/sms', smsBody(data));
    toast('সেভ হয়েছে');
    reload();
  });
  return (
    <Screen title="SMS কখন যাবে" navigation={navigation} footer={data ? <Button title="সেভ করুন" busy={busy} onPress={save} /> : null}>
      {error ? <Problem error={error} retry={reload} /> : !data ? <Loading /> : (
        <>
          {!data.enabled ? <Card style={{ backgroundColor: C.amberSoft }}><T color={C.amber}>SMS এখন বন্ধ। “SMS সংযোগ” পাতা থেকে চালু করুন।</T></Card> : null}
          <T size={12.5} color={C.muted}>লেখায় ব্যবহার করা যায়: {'{customer} {amount} {due} {memo} {shop} {date} {password} {collected} {items}'}</T>
          {Object.entries(data.events).map(([key, e]) => (
            <Card key={key} style={{ gap: 8 }}>
              <Toggle label={e.label} sub={`যাবে: ${e.to}`} value={e.on} onChange={(on) => setEvent(key, { on })} />
              <Input multiline maxLength={480} accessibilityLabel={`${e.label}-এর বার্তা`} value={e.template} onChangeText={(template) => setEvent(key, { template })} />
              <T size={12} color={C.muted}>{e.template.length} অক্ষর · আনুমানিক {Math.max(1, Math.ceil(e.template.length / (e.template.length > 70 ? 67 : 70)))}টি SMS</T>
            </Card>
          ))}
        </>
      )}
    </Screen>
  );
}

export function SmsSend({ navigation }) {
  const [party, setParty] = useState(null);
  const [mobile, setMobile] = useState('');
  const [message, setMessage] = useState('');
  const [busy, run] = useSaver();
  const send = () => run(async () => {
    await post('sms/send', { mobile: latin(mobile), message });
    toast('SMS পাঠানো হচ্ছে');
    setMessage('');
  });
  return (
    <Screen title="SMS পাঠান" navigation={navigation} footer={<Button icon="send" title="পাঠান" busy={busy} disabled={!mobile || !message.trim()} onPress={send} />}>
      <Card style={{ gap: 10 }}>
        <PartyPicker label="কাস্টমার (ঐচ্ছিক)" value={party} onChange={(p) => { setParty(p); if (p) setMobile(p.mobile || ''); }} />
        <Input label="মোবাইল নম্বর" keyboardType="phone-pad" value={mobile} onChangeText={setMobile} />
        <Input label="বার্তা" multiline maxLength={480} value={message} onChangeText={setMessage} />
        <T size={12.5} color={C.muted}>{message.length} অক্ষর</T>
      </Card>
    </Screen>
  );
}

const SMS_STATUS = { queued: ['অপেক্ষায়', 'amber'], sending: ['পাঠানো হচ্ছে', 'amber'], sent: ['গেছে', 'green'], failed: ['ব্যর্থ', 'red'] };

export function SmsLog({ navigation }) {
  const list = useRef(null);
  const resend = async (row) => {
    await post(`sms/${row.id}/resend`);
    toast('আবার পাঠানো হচ্ছে');
    list.current?.reload();
  };
  return (
    <Screen title="SMS ইতিহাস" navigation={navigation} scroll={false}>
      <PagedList ref={list} path="sms/log" empty="কোনো SMS পাঠানো হয়নি" render={(r) => (
        <Row title={r.mobile} sub={`${dateTime(r.created_at)}${r.response ? ` · ${r.response}` : ''}`} note={SMS_STATUS[r.status]?.[0]} noteTone={SMS_STATUS[r.status]?.[1]}>
          <T size={13.5}>{r.message}</T>
          {r.status === 'failed' ? <Button small kind="soft" title="আবার পাঠান" style={{ alignSelf: 'flex-end' }} onPress={() => resend(r)} /> : null}
        </Row>
      )} />
    </Screen>
  );
}
