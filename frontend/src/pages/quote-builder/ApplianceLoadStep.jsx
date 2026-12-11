import { useRef, useState } from 'react';
import {
    APPLIANCES, HP_OPTIONS, DAY_SLOTS, NIGHT_SLOTS, PACKAGES, DEFAULT_RATE_PER_KWH,
    computeRow, isRowComplete, exceedsLargestPackage, formatHour, formatWhole, formatDecimal, monthLabel, peso,
} from '../../services/solarEngine';
import StepBanner from './StepBanner';
import { Q, qs } from './calcTheme';

// A new, empty appliance. The id only exists so React can tell rows apart.
function newRow() {
    return {
        id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        appliance: 'other',
        customName: '',
        hp: '1',
        watts: '',
        qty: '',
        dayFrom: '',
        dayTo: '',
        nightFrom: '',
        nightTo: '',
    };
}

// One field change on the appliance in the form, cleaned up
function applyRowChange(row, key, rawValue) {
    // Watts and quantity are whole numbers, so strip anything else as they type
    const value = key === 'watts' || key === 'qty' ? rawValue.replace(/[^0-9]/g, '') : rawValue;
    const next = { ...row, [key]: value };

    // If a new "from" hour is at or after the "to" hour, clear "to" so the
    // appliance never holds an impossible time range
    if (key === 'dayFrom' && value !== '' && next.dayTo !== '' && Number(next.dayTo) <= Number(value)) {
        next.dayTo = '';
    }
    if (key === 'nightFrom' && value !== '' && next.nightTo !== '' && Number(next.nightTo) <= Number(value)) {
        next.nightTo = '';
    }
    return next;
}

// True when something was typed or picked in the form (besides the type)
function hasInput(row) {
    return ['customName', 'watts', 'qty', 'dayFrom', 'dayTo', 'nightFrom', 'nightTo']
        .some((key) => String(row[key]).trim() !== '');
}

// STEP 1 — the appliance list, the live recommendation, and the two
// reference bills. The list (rows) lives in QuotationFormPage; this component
// keeps only the one appliance being typed or edited in the form. Pressing
// "Add to list" hands a finished appliance to the page (onAddRow), and the
// table below the form shows everything added so far, so the page stays short
// however many appliances there are.
export default function ApplianceLoadStep({
    rows, load, selection, savings, timeFormat, attempted, loadReady,
    bills, onTimeFormatChange, onAddRow, onUpdateRow, onRemoveRow,
    onBillChange, onContinue,
}) {
    const hour = (h) => formatHour(h, timeFormat);
    const formRef = useRef(null);

    // The appliance in the form; editingId is the row it came from (null = adding)
    const [entry, setEntry] = useState(newRow);
    const [editingId, setEditingId] = useState(null);
    // "Required" shows once a field was left (touched) or Add was pressed (formAttempted)
    const [touched, setTouched] = useState({});
    const [formAttempted, setFormAttempted] = useState(false);
    const [pendingMsg, setPendingMsg] = useState('');

    const hasLoad = load.totalLoad > 0;
    const recommended = PACKAGES[selection.recommendedPkgIndex];
    const tooBig = exceedsLargestPackage(load.inverterSize);
    const editingIndex = rows.findIndex((row) => row.id === editingId);

    const resetForm = () => {
        setEntry(newRow());
        setEditingId(null);
        setTouched({});
        setFormAttempted(false);
    };

    const changeEntry = (key, value) => {
        setEntry((prev) => applyRowChange(prev, key, value));
        setPendingMsg('');
    };

    const saveEntry = () => {
        if (!isRowComplete(entry)) {
            setFormAttempted(true);
            return;
        }
        if (editingId) onUpdateRow(entry);
        else onAddRow(entry);
        resetForm();
        setPendingMsg('');
    };

    const startEdit = (row) => {
        setEntry({ ...row });
        setEditingId(row.id);
        setTouched({});
        setFormAttempted(false);
        setPendingMsg('');
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const removeRow = (id) => {
        if (id === editingId) resetForm();
        onRemoveRow(id);
    };

    // A filled-in appliance still in the form is added on the way to Step 2;
    // a half-filled one has to be finished or cleared first
    const handleCompute = () => {
        if (editingId) {
            setPendingMsg('Save or cancel the changes to the appliance in the form first.');
            return;
        }
        if (hasInput(entry)) {
            if (isRowComplete(entry)) {
                onContinue(entry);
                resetForm();
            } else {
                setFormAttempted(true);
                setPendingMsg('Add the appliance in the form to your list, or clear it.');
            }
            return;
        }
        onContinue();
    };

    return (
        <div className="se-step" style={qs.page}>
            <StepBanner screen="load" title="Request a quotation" subtitle="Tell us what you want to run on solar" />

            {/* ================= Appliances ================= */}
            <section aria-labelledby="appl-h" style={qs.card}>
                <div style={qs.cardHead}>
                    <div style={{ minWidth: 0 }}>
                        <h2 id="appl-h" style={qs.h2}>Your appliances</h2>
                        <p style={qs.sub}>Fill in one appliance, press <strong>Add to list</strong>, then add the next. We use this to size your system.</p>
                        {/* Reminders: the anonymous calculator tracking (quoteTracker.js) and required fields */}
                        <p style={styles.smallNote}>
                            Your visit stays anonymous until you send a request.{' '}
                            <a href="/privacy" target="_blank" rel="noopener noreferrer" style={{ color: Q.green, fontWeight: 600 }}>
                                Privacy Policy
                            </a>
                            {' · '}Fields with <span style={styles.req}>*</span> are required.
                        </p>
                    </div>
                    <TimeFormatToggle value={timeFormat} onChange={onTimeFormatChange} />
                </div>

                <div style={styles.listBody}>
                    <div ref={formRef}>
                        <ApplianceForm
                            row={entry}
                            n={editingIndex >= 0 ? editingIndex + 1 : null}
                            hour={hour}
                            wattsInvalid={Boolean(touched.watts) || formAttempted}
                            qtyInvalid={Boolean(touched.qty) || formAttempted}
                            onChange={changeEntry}
                            onTouch={(key) => setTouched((prev) => ({ ...prev, [key]: true }))}
                            onSave={saveEntry}
                            onCancel={resetForm}
                        />
                    </div>

                    <ApplianceTable
                        rows={rows}
                        hour={hour}
                        editingId={editingId}
                        onEdit={startEdit}
                        onRemove={removeRow}
                    />
                </div>

                <div style={styles.listFoot}>
                    <span style={{ fontSize: '13px', color: Q.muted }}>
                        Aircon and water pump: hp × 800 W. Others: the wattage on the unit's label.
                    </span>
                    <div style={styles.totalPill}>
                        <span style={{ color: '#1F4D3A' }}>Total daily use</span>
                        <span style={{ fontSize: '20px', fontWeight: 700, color: Q.green }}>{formatWhole(load.grand)} Wh</span>
                    </div>
                </div>
            </section>

            {/* ================= Live recommendation ================= */}
            <section aria-labelledby="rec-h" style={qs.card}>
                <div style={{ ...qs.cardHead, display: 'block' }}>
                    <h2 id="rec-h" style={qs.h2}>Recommended system</h2>
                    <p style={qs.sub}>Worked out from your appliances. It updates as you edit the list.</p>
                </div>
                {hasLoad ? (
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: '20px', padding: '20px' }}>
                        <div style={{ flex: '3 1 420px', minWidth: 0, display: 'flex', flexWrap: 'wrap', alignItems: 'stretch', gap: '8px' }}>
                            <SumBox label="Total load" value={`${formatWhole(load.totalLoad)} W`} note="All appliances on at once" />
                            <span aria-hidden="true" style={styles.op}>+</span>
                            <SumBox label="Safety buffer" value="2,000 W" note="For startup surges" />
                            <span aria-hidden="true" style={styles.op}>=</span>
                            <SumBox label="Inverter size needed" value={`${formatWhole(load.inverterSize)} W`} note="Minimum to run everything" highlight />
                        </div>
                        <div style={styles.pkgCard}>
                            <div style={styles.pkgEyebrow}>Our package for you</div>
                            <div style={{ marginTop: '2px', fontSize: '26px', fontWeight: 700 }}>
                                {recommended.kw} kW hybrid inverter
                            </div>
                            <div style={{ color: Q.stripText }}>
                                {tooBig
                                    ? `Bigger than our ${recommended.kw} kW package. Our engineer will check it after review.`
                                    : `Covers up to ${formatWhole(recommended.watts)} W, enough for your ${formatWhole(load.inverterSize)} W`}
                            </div>
                            <div
                                role="img"
                                aria-label={`Packages ${PACKAGES[0].kw} to ${PACKAGES[PACKAGES.length - 1].kw} kW, ${recommended.kw} kW selected`}
                                style={{ display: 'flex', gap: '4px', marginTop: '12px' }}
                            >
                                {PACKAGES.map((p, i) => (
                                    <span key={p.kw} style={styles.pkgChip(i === selection.recommendedPkgIndex)}>{p.kw} kW</span>
                                ))}
                            </div>
                        </div>
                    </div>
                ) : (
                    <p style={{ margin: 0, padding: '24px 20px', color: Q.muted }}>
                        Add watts and quantity for at least one appliance to see a recommendation.
                    </p>
                )}
            </section>

            {/* ================= Reference bills ================= */}
            <section aria-labelledby="bill-h" style={qs.card}>
                <div style={qs.cardHead}>
                    <div style={{ minWidth: 0 }}>
                        <h2 id="bill-h" style={{ ...qs.h2, display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                            Recent electricity bills
                            <span style={styles.optionalChip}>Optional</span>
                        </h2>
                        <p style={qs.sub}>Only used to estimate your savings. With the kWh, we can use your exact rate.</p>
                    </div>
                    <span style={styles.ratePill(savings.rateSource === 'bill')}>
                        {savings.rateSource === 'bill'
                            ? `Your rate: ₱${savings.rate.toFixed(2)}/kWh`
                            : `No bill yet: we'll use SORECO's ${peso(DEFAULT_RATE_PER_KWH)}/kWh`}
                    </span>
                </div>
                <div style={styles.billGrid}>
                    {bills.map((bill, i) => (
                        <BillCard
                            key={i}
                            index={i}
                            bill={bill}
                            mostRecentPeriod={bills[0].period}
                            onChange={(key, e) => onBillChange(i, key, e)}
                        />
                    ))}
                </div>
            </section>

            <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'flex-end', alignItems: 'center', gap: '12px' }}>
                {pendingMsg || (!loadReady && attempted) ? (
                    <span role="alert" style={{ ...qs.alert, padding: '9px 12px' }}>
                        {pendingMsg || 'Add at least one appliance to the list to continue.'}
                    </span>
                ) : (
                    <span style={{ color: Q.muted }}>
                        {loadReady
                            ? `${rows.length} appliance${rows.length === 1 ? '' : 's'} · ${formatWhole(load.grand)} Wh a day`
                            : 'Add at least one appliance to the list.'}
                    </span>
                )}
                {/* Still pressable when not ready, so it can show what's missing */}
                <button
                    type="button"
                    className="c-btn c-btn-primary"
                    aria-disabled={!loadReady && !isRowComplete(entry)}
                    onClick={handleCompute}
                    style={qs.bigBtn}
                >
                    Compute recommendation
                    <ArrowGlyph />
                </button>
            </div>
        </div>
    );
}

// ----------------------------------------------------------------------------

function TimeFormatToggle({ value, onChange }) {
    const options = [{ id: '24', label: '24-hour' }, { id: '12', label: 'AM / PM' }];

    return (
        <div role="group" aria-label="Time format" style={styles.segments}>
            {options.map((option) => (
                <button
                    key={option.id}
                    type="button"
                    className="c-seg"
                    aria-pressed={value === option.id}
                    onClick={() => onChange(option.id)}
                    style={{ height: '32px', padding: '0 12px' }}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

// The one appliance form: adds a new appliance, or edits one from the table (n set)
function ApplianceForm({ row, n, hour, wattsInvalid, qtyInvalid, onChange, onTouch, onSave, onCancel }) {
    // Recompute this appliance's numbers so we can show watts and hours
    const c = computeRow(row);
    const editing = n !== null;
    const wattsMissing = !c.usesHp && !(Number(row.watts) > 0) && wattsInvalid;
    const qtyMissing = !(Number(row.qty) > 0) && qtyInvalid;
    const wh = c.dayWh + c.nightWh;

    // Hour dropdown options. "From" can't be the last slot, and "to" only
    // lists hours after the chosen "from".
    const nightLabel = (h) => hour(h) + (h >= 24 ? ' +1' : '');
    const dayFromOptions = DAY_SLOTS.slice(0, -1);
    const dayToOptions = DAY_SLOTS.filter((h) => h > (row.dayFrom === '' ? DAY_SLOTS[0] : Number(row.dayFrom)));
    const nightFromOptions = NIGHT_SLOTS.slice(0, -1);
    const nightToOptions = NIGHT_SLOTS.filter((h) => h > (row.nightFrom === '' ? NIGHT_SLOTS[0] : Number(row.nightFrom)));

    // The 24 hours from 8 AM, coloured where the appliance is on (a picture only)
    const inRange = (h, from, to) => from !== '' && to !== '' && h >= Number(from) && h < Number(to);
    const bar = Array.from({ length: 24 }, (_, k) => {
        const h = 8 + k;
        const day = h < 16;
        const used = day ? inRange(h, row.dayFrom, row.dayTo) : inRange(h, row.nightFrom, row.nightTo);
        return used ? (day ? '#D49A23' : '#3F7CC0') : (day ? '#F6E7C1' : '#DCE7F3');
    });

    return (
        <form
            aria-labelledby="appl-form-h"
            onSubmit={(e) => { e.preventDefault(); onSave(); }}
            style={styles.formCard}
        >
            <div style={styles.formHead}>
                <span aria-hidden="true" style={styles.numTile}>{editing ? n : <PlusGlyph />}</span>
                <h3 id="appl-form-h" style={{ margin: 0, fontSize: '15px', fontWeight: 700, flex: '0 1 auto' }}>
                    {editing ? `Editing appliance #${n}` : 'Add an appliance'}
                </h3>
                <div style={{ flex: '1 1 260px', display: 'flex', flexWrap: 'wrap', gap: '8px', minWidth: 0 }}>
                    <label style={{ flex: '1 1 200px', minWidth: 0 }}>
                        <span style={qs.srOnly}>Appliance</span>
                        <select
                            value={row.appliance}
                            onChange={(e) => onChange('appliance', e.target.value)}
                            style={{ ...qs.field(false), fontSize: '16px', fontWeight: 600, cursor: 'pointer' }}
                        >
                            {APPLIANCES.map((a) => <option key={a.id} value={a.id}>{a.label}</option>)}
                        </select>
                    </label>
                    {row.appliance === 'other' && (
                        <label style={{ flex: '1 1 200px', minWidth: 0 }}>
                            <span style={qs.srOnly}>Name of the appliance</span>
                            <input
                                value={row.customName}
                                onChange={(e) => onChange('customName', e.target.value)}
                                placeholder="Name the appliance, e.g. Refrigerator"
                                style={{ ...qs.field(false), fontSize: '15px' }}
                            />
                        </label>
                    )}
                </div>
                <span style={{ fontSize: '13px', color: wh ? '#1F6B45' : Q.subtle, whiteSpace: 'nowrap' }}>
                    {wh ? `About ${formatWhole(wh)} Wh a day` : 'Fill in watts, quantity and hours'}
                </span>
            </div>

            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '20px 32px', padding: '16px' }}>
                {/* ----- Power ----- */}
                <fieldset style={{ flex: '1 1 280px', margin: 0, padding: 0, border: 'none', minWidth: 0 }}>
                    <legend style={qs.legend}>Power</legend>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', gap: '10px' }}>
                        <label style={styles.fieldWrap}>
                            <span style={qs.label}>Horsepower</span>
                            {c.usesHp ? (
                                <select value={row.hp} onChange={(e) => onChange('hp', e.target.value)} style={{ ...qs.field(false), cursor: 'pointer' }}>
                                    {HP_OPTIONS.map((hp) => <option key={hp} value={String(hp)}>{hp} hp</option>)}
                                </select>
                            ) : (
                                <span style={styles.notNeeded}>Not needed</span>
                            )}
                        </label>
                        <label style={styles.fieldWrap}>
                            <span style={qs.label}>Watts <span aria-hidden="true" style={styles.req}>*</span></span>
                            {c.usesHp ? (
                                <span style={{ ...qs.readonly, justifyContent: 'space-between', fontWeight: 600 }}>
                                    {formatWhole(c.watts)} W
                                    <span style={{ fontSize: '12px', fontWeight: 400, color: Q.muted }}>auto</span>
                                </span>
                            ) : (
                                <>
                                    <input
                                        value={row.watts}
                                        onChange={(e) => onChange('watts', e.target.value)}
                                        onBlur={() => onTouch('watts')}
                                        inputMode="numeric"
                                        placeholder="e.g. 150"
                                        aria-required="true"
                                        aria-invalid={wattsMissing}
                                        style={qs.field(wattsMissing)}
                                    />
                                    {wattsMissing && <span style={qs.error}>Required</span>}
                                </>
                            )}
                        </label>
                        <label style={styles.fieldWrap}>
                            <span style={qs.label}>Quantity <span aria-hidden="true" style={styles.req}>*</span></span>
                            <input
                                value={row.qty}
                                onChange={(e) => onChange('qty', e.target.value)}
                                onBlur={() => onTouch('qty')}
                                inputMode="numeric"
                                placeholder="e.g. 1"
                                aria-required="true"
                                aria-invalid={qtyMissing}
                                style={qs.field(qtyMissing)}
                            />
                            {qtyMissing && <span style={qs.error}>Required</span>}
                        </label>
                    </div>
                    <p style={{ margin: '8px 0 0', fontSize: '13px', color: Q.muted }}>
                        {c.usesHp ? 'Watts = horsepower × 800 W.' : "Use the wattage on the appliance's label."}
                    </p>
                </fieldset>

                {/* ----- Hours ----- */}
                <fieldset style={{ flex: '2 1 460px', margin: 0, padding: 0, border: 'none', minWidth: 0 }}>
                    <legend style={qs.legend}>When do you use it?</legend>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(220px, 100%), 1fr))', gap: '10px' }}>
                        <HourRange
                            day
                            title="Daytime"
                            range={`${hour(8)} – ${hour(16)}`}
                            from={row.dayFrom}
                            to={row.dayTo}
                            fromOptions={dayFromOptions}
                            toOptions={dayToOptions}
                            label={hour}
                            hours={c.dayHours}
                            onFrom={(value) => onChange('dayFrom', value)}
                            onTo={(value) => onChange('dayTo', value)}
                        />
                        <HourRange
                            title="Nighttime"
                            range={`${hour(16)} – ${hour(8)}`}
                            from={row.nightFrom}
                            to={row.nightTo}
                            fromOptions={nightFromOptions}
                            toOptions={nightToOptions}
                            label={nightLabel}
                            hours={c.nightHours}
                            onFrom={(value) => onChange('nightFrom', value)}
                            onTo={(value) => onChange('nightTo', value)}
                        />
                    </div>
                    <div style={{ marginTop: '10px' }}>
                        <div role="img" aria-label={`Used ${formatDecimal(c.dayHours + c.nightHours)} hours a day`} style={styles.dayBar}>
                            {bar.map((color, k) => <span key={k} style={{ background: color }} />)}
                        </div>
                        <div aria-hidden="true" style={styles.dayBarScale}>
                            <span>{hour(8)}</span><span>{hour(16)}</span><span>{hour(0)}</span><span>{hour(8)}</span>
                        </div>
                    </div>
                </fieldset>
            </div>

            <div style={styles.formFoot}>
                {editing && (
                    <button type="button" className="c-btn c-btn-secondary" onClick={onCancel} style={{ height: '40px', fontSize: '14px' }}>
                        Cancel
                    </button>
                )}
                <button type="submit" className="c-btn c-btn-primary" style={{ height: '40px', fontSize: '14px' }}>
                    {editing ? 'Save changes' : <><PlusGlyph />Add to list</>}
                </button>
            </div>
        </form>
    );
}

// The appliances added so far: a table on wider screens, stacked cards on
// phones (engine.css switches between them)
function ApplianceTable({ rows, hour, editingId, onEdit, onRemove }) {
    if (rows.length === 0) {
        return (
            <p style={styles.emptyList}>
                <strong style={{ color: Q.ink }}>No appliances yet.</strong> Fill in the form above and press Add to list.
            </p>
        );
    }

    const nightLabel = (h) => hour(h) + (Number(h) >= 24 ? ' +1' : '');
    const items = rows.map((row, i) => {
        const c = computeRow(row);
        return {
            row,
            n: i + 1,
            name: c.name || 'Appliance',
            watts: c.usesHp ? `${row.hp} hp · ${formatWhole(c.watts)} W` : `${formatWhole(c.watts)} W`,
            qty: c.qty,
            day: c.dayHours ? `${hour(Number(row.dayFrom))}–${hour(Number(row.dayTo))}` : '—',
            night: c.nightHours ? `${nightLabel(Number(row.nightFrom))}–${nightLabel(Number(row.nightTo))}` : '—',
            wh: formatWhole(c.dayWh + c.nightWh),
            editing: row.id === editingId,
        };
    });

    const actions = (item) => (item.editing ? (
        <span style={styles.editingTag}>Editing above</span>
    ) : (
        <span style={{ display: 'flex', justifyContent: 'flex-end', gap: '6px' }}>
            <button
                type="button"
                className="c-btn c-btn-secondary"
                onClick={() => onEdit(item.row)}
                aria-label={`Edit ${item.name}`}
                style={styles.rowBtn}
            >
                Edit
            </button>
            <button
                type="button"
                className="c-btn c-btn-danger"
                onClick={() => onRemove(item.row.id)}
                aria-label={`Remove ${item.name}`}
                style={{ ...styles.rowBtn, borderColor: 'transparent' }}
            >
                <TrashGlyph />
                Remove
            </button>
        </span>
    ));

    return (
        <>
            <div className="se-appl-table-wrap" style={styles.tableWrap}>
                <table style={styles.table}>
                    <caption style={qs.srOnly}>Appliances added</caption>
                    <thead>
                        <tr>
                            <th scope="col" style={styles.th}>#</th>
                            <th scope="col" style={styles.th}>Appliance</th>
                            <th scope="col" style={styles.th}>Watts</th>
                            <th scope="col" style={styles.th}>Qty</th>
                            <th scope="col" style={styles.th}>Daytime</th>
                            <th scope="col" style={styles.th}>Nighttime</th>
                            <th scope="col" style={{ ...styles.th, textAlign: 'right' }}>Wh/day</th>
                            <th scope="col" style={{ ...styles.th, textAlign: 'right' }}><span style={qs.srOnly}>Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((item) => (
                            <tr key={item.row.id} style={item.editing ? styles.editingRow : undefined}>
                                <td style={{ ...styles.td, color: Q.muted, fontWeight: 700 }}>{item.n}</td>
                                <td style={{ ...styles.td, fontWeight: 600 }}>{item.name}</td>
                                <td style={styles.td}>{item.watts}</td>
                                <td style={styles.td}>{item.qty}</td>
                                <td style={styles.td}>{item.day}</td>
                                <td style={styles.td}>{item.night}</td>
                                <td style={{ ...styles.td, textAlign: 'right', fontWeight: 700 }}>{item.wh}</td>
                                <td style={{ ...styles.td, textAlign: 'right' }}>{actions(item)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="se-appl-cards" aria-label="Appliances added" style={styles.cardList}>
                {items.map((item) => (
                    <li key={item.row.id} style={styles.applItem(item.editing)}>
                        <div style={{ display: 'flex', justifyContent: 'space-between', gap: '8px' }}>
                            <strong>{item.n} · {item.name}</strong>
                            <strong style={{ color: Q.green, whiteSpace: 'nowrap' }}>{item.wh} Wh</strong>
                        </div>
                        <div style={{ color: Q.body }}>{item.watts} × {item.qty}</div>
                        <div style={{ display: 'flex', flexWrap: 'wrap', gap: '4px 14px', fontSize: '13px', color: Q.body }}>
                            <span>Day {item.day}</span>
                            <span>Night {item.night}</span>
                        </div>
                        <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: '4px' }}>{actions(item)}</div>
                    </li>
                ))}
            </ul>
        </>
    );
}

const SUN = 'M12 4V2M12 22v-2M4 12H2M22 12h-2M5.6 5.6 4.2 4.2M19.8 19.8l-1.4-1.4M5.6 18.4l-1.4 1.4M19.8 4.2l-1.4 1.4M12 8a4 4 0 1 1 0 8 4 4 0 0 1 0-8z';
const MOON = 'M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z';

function HourRange({ day, title, range, from, to, fromOptions, toOptions, label, hours, onFrom, onTo }) {
    const halfSet = from !== '' && to === '';
    const selectStyle = { ...qs.field(false), height: '38px', padding: '0 6px', cursor: 'pointer' };

    return (
        <div style={styles.period(day, hours > 0)}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: '8px', marginBottom: '6px' }}>
                <span style={{ display: 'flex', alignItems: 'center', gap: '6px', fontWeight: 700 }}>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke={day ? '#B07A12' : '#3F7CC0'} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <path d={day ? SUN : MOON} />
                    </svg>
                    {title}
                </span>
                <span style={{ fontSize: '12px', color: Q.muted }}>{range}</span>
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) auto minmax(0,1fr)', alignItems: 'center', gap: '6px' }}>
                <label>
                    <span style={qs.srOnly}>{title} start</span>
                    <select value={from} onChange={(e) => onFrom(e.target.value)} style={selectStyle}>
                        <option value="">—</option>
                        {fromOptions.map((h) => <option key={h} value={String(h)}>{label(h)}</option>)}
                    </select>
                </label>
                <span aria-hidden="true" style={{ color: Q.subtle }}>to</span>
                <label>
                    <span style={qs.srOnly}>{title} end</span>
                    <select value={to} onChange={(e) => onTo(e.target.value)} style={selectStyle}>
                        <option value="">—</option>
                        {toOptions.map((h) => <option key={h} value={String(h)}>{label(h)}</option>)}
                    </select>
                </label>
            </div>
            <div style={{ marginTop: '6px', fontSize: '13px', fontWeight: 600, color: hours ? Q.ink : halfSet ? '#A4410E' : Q.subtle }}>
                {hours ? `${formatDecimal(hours)} hour${hours === 1 ? '' : 's'}` : halfSet ? 'Pick an end time' : 'Not used'}
            </div>
        </div>
    );
}

function SumBox({ label, value, note, highlight }) {
    return (
        <div style={styles.sumBox(highlight)}>
            <div style={{ fontSize: '13px', color: highlight ? '#1F4D3A' : Q.muted }}>{label}</div>
            <div style={{ fontSize: '22px', fontWeight: 700, color: highlight ? Q.green : Q.ink }}>{value}</div>
            <div style={{ fontSize: '12px', color: highlight ? '#1F4D3A' : Q.subtle }}>{note}</div>
        </div>
    );
}

function BillCard({ index, bill, mostRecentPeriod, onChange }) {
    // Bill 2's month isn't picked: it's always the month right before bill 1
    // (QuotationFormPage keeps it in step), so it's shown as fixed text.
    const isEarlierBill = index === 1;
    const waiting = isEarlierBill && !mostRecentPeriod;

    return (
        <fieldset style={{ ...styles.billCard, background: waiting ? Q.headBg : '#FFFFFF' }}>
            <legend style={{ ...qs.legend, padding: '0 6px', marginLeft: '-6px', marginBottom: 0 }}>
                {index === 0 ? 'Most recent bill' : 'The month before'}
            </legend>
            <div className="se-bill-fields" style={styles.billFields}>
                {isEarlierBill ? (
                    <div style={styles.fieldWrap}>
                        <span style={qs.label}>Billing month</span>
                        <span style={{ ...qs.readonly, color: mostRecentPeriod ? Q.ink : Q.subtle }}>
                            {mostRecentPeriod ? monthLabel(bill.period) : '—'}
                        </span>
                    </div>
                ) : (
                    <label style={styles.fieldWrap}>
                        <span style={qs.label}>Billing month</span>
                        <input type="month" value={bill.period} onChange={(e) => onChange('period', e)} style={qs.field(false)} />
                    </label>
                )}
                <label style={styles.fieldWrap}>
                    <span style={qs.label}>Amount (₱)</span>
                    <input value={bill.amount} onChange={(e) => onChange('amount', e)} inputMode="decimal" placeholder="0.00" style={qs.field(false)} />
                </label>
                <label style={styles.fieldWrap}>
                    <span style={qs.label}>kWh used</span>
                    <input value={bill.kwh} onChange={(e) => onChange('kwh', e)} inputMode="decimal" placeholder="On the bill" style={qs.field(false)} />
                </label>
            </div>
            {isEarlierBill && (
                <p style={{ margin: '8px 0 0', fontSize: '13px', color: Q.muted }}>
                    {mostRecentPeriod
                        ? 'Set automatically. Adding a second month makes the estimate steadier.'
                        : 'Fill in the most recent bill first. We fill in this month for you.'}
                </p>
            )}
        </fieldset>
    );
}

function PlusGlyph() {
    return (
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M12 5v14" /><path d="M5 12h14" />
        </svg>
    );
}

function TrashGlyph() {
    return (
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M4 7h16" /><path d="M6 7l1 13h10l1-13" /><path d="M9 7V4h6v3" />
        </svg>
    );
}

export function ArrowGlyph() {
    return (
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M5 12h14" /><path d="m12 5 7 7-7 7" />
        </svg>
    );
}

const styles = {
    smallNote: { margin: '6px 0 0', fontSize: '13px', color: Q.muted },
    req: { color: Q.danger, fontWeight: 700 },
    segments: { display: 'flex', border: `1px solid ${Q.control}`, borderRadius: '6px', padding: '3px', gap: '2px' },
    listBody: { padding: '16px 20px', display: 'flex', flexDirection: 'column', gap: '16px' },
    formCard: { margin: 0, border: `1px solid ${Q.tintBorder}`, borderRadius: '6px', background: '#FFFFFF' },
    formHead: {
        display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '10px 14px', padding: '14px 16px',
        borderBottom: `1px solid ${Q.tintBorder}`, background: Q.tintSoft, borderRadius: '6px 6px 0 0',
    },
    formFoot: {
        display: 'flex', flexWrap: 'wrap', justifyContent: 'flex-end', gap: '8px', padding: '0 16px 16px',
    },
    numTile: {
        width: '26px', height: '26px', borderRadius: '6px', background: Q.green, color: '#FFFFFF', fontSize: '13px',
        fontWeight: 700, display: 'flex', alignItems: 'center', justifyContent: 'center', flex: 'none',
    },
    emptyList: {
        margin: 0, padding: '22px 16px', textAlign: 'center', color: Q.muted,
        border: `1px dashed ${Q.line}`, borderRadius: '6px',
    },
    tableWrap: { border: `1px solid ${Q.line}`, borderRadius: '6px', overflowX: 'auto' },
    table: { width: '100%', borderCollapse: 'collapse', fontSize: '14px' },
    th: {
        textAlign: 'left', padding: '10px 12px', background: Q.headBg, borderBottom: `1px solid ${Q.line}`,
        fontSize: '12px', fontWeight: 700, letterSpacing: '0.04em', textTransform: 'uppercase', color: Q.muted,
        whiteSpace: 'nowrap',
    },
    td: { padding: '10px 12px', borderBottom: `1px solid ${Q.rowLine}`, verticalAlign: 'middle', whiteSpace: 'nowrap' },
    editingRow: { background: Q.tint, boxShadow: `inset 4px 0 0 ${Q.green}` },
    editingTag: { fontSize: '13px', fontWeight: 700, color: '#1F6B45', whiteSpace: 'nowrap' },
    rowBtn: { height: '34px', padding: '0 12px', fontSize: '13px' },
    cardList: { listStyle: 'none', margin: 0, padding: 0, flexDirection: 'column', gap: '10px' },
    applItem: (editing) => ({
        border: `1px solid ${editing ? Q.tintBorder : Q.line}`, background: editing ? Q.tint : '#FFFFFF',
        borderRadius: '6px', padding: '12px 14px', display: 'flex', flexDirection: 'column', gap: '6px',
    }),
    fieldWrap: { display: 'flex', flexDirection: 'column', gap: '4px', minWidth: 0 },
    notNeeded: {
        height: '40px', boxSizing: 'border-box', display: 'flex', alignItems: 'center', padding: '0 10px',
        border: `1px dashed ${Q.line}`, borderRadius: '6px', color: Q.subtle, fontSize: '13px',
    },
    period: (day, used) => ({
        border: `1px solid ${used ? (day ? '#F1DFB0' : '#C9DBEE') : Q.line}`,
        background: used ? (day ? '#FFFBF0' : '#F4F8FC') : '#FFFFFF',
        borderRadius: '6px', padding: '10px 12px', minWidth: 0,
    }),
    dayBar: {
        display: 'grid', gridTemplateColumns: 'repeat(24, minmax(0, 1fr))', gap: '1px', height: '14px',
        borderRadius: '3px', overflow: 'hidden',
    },
    dayBarScale: { display: 'flex', justifyContent: 'space-between', fontSize: '11px', color: Q.subtle, marginTop: '3px' },
    listFoot: {
        display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: '12px',
        padding: '14px 20px 18px', borderTop: `1px solid ${Q.line}`,
    },
    totalPill: { display: 'flex', alignItems: 'baseline', gap: '10px', padding: '8px 14px', background: Q.tint, borderRadius: '6px' },
    op: { alignSelf: 'center', fontSize: '20px', fontWeight: 700, color: Q.subtle },
    sumBox: (highlight) => ({
        flex: '1 1 110px', border: `1px solid ${highlight ? Q.tintBorder : Q.line}`, background: highlight ? Q.tintSoft : '#FFFFFF',
        borderRadius: '6px', padding: '12px 14px', minWidth: 0,
    }),
    pkgCard: { flex: '2 1 280px', minWidth: 0, background: Q.green, color: '#FFFFFF', borderRadius: '6px', padding: '16px 18px' },
    pkgEyebrow: { fontSize: '12px', fontWeight: 600, letterSpacing: '0.06em', textTransform: 'uppercase', color: Q.gold },
    pkgChip: (on) => ({
        flex: 1, textAlign: 'center', padding: '4px 0', borderRadius: '4px', fontSize: '12px', fontWeight: 700,
        background: on ? Q.gold : 'rgba(255,255,255,0.1)', color: on ? Q.onGold : Q.stripText,
    }),
    optionalChip: { fontSize: '12px', fontWeight: 600, color: Q.muted, background: '#EEEFEC', borderRadius: '4px', padding: '1px 8px' },
    ratePill: (own) => ({
        display: 'flex', alignItems: 'center', gap: '8px', padding: '6px 12px', borderRadius: '6px',
        background: own ? Q.tint : '#F3F4F1', color: own ? '#1F6B45' : Q.body, fontSize: '13px', fontWeight: 600,
    }),
    billGrid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(300px, 100%), 1fr))', gap: '16px', padding: '20px' },
    billCard: { margin: 0, padding: '14px 16px', border: `1px solid ${Q.line}`, borderRadius: '6px', minWidth: 0 },
    billFields: { display: 'grid', gridTemplateColumns: 'minmax(0,1.3fr) minmax(0,1fr) minmax(0,1fr)', gap: '10px' },
};
