# Product prompt examples

In **Stores → Configuration → Services → AI Integration → AI Data Enrichment → Product Fields Auto-Generation**,
select the target attribute and paste the prompt into its row. Edit it to match your catalog.

These examples use the same sample product. Each example stands alone. The outputs illustrate
the requested format and can vary by model.

| Source attribute | Sample value |
| --- | --- |
| `name` | Alder Daypack |
| `sku` | ALD-18-NV |
| `short_description` | Navy 18 L daypack with a padded sleeve for a 13-inch laptop. |
| `description` | The navy Alder Daypack holds 18 L. It has a padded sleeve for a 13-inch laptop, two side pockets and a zippered front pocket. |
| `features` (custom text) | Two side pockets for water bottles. Zippered front pocket for keys or a travel pass. |
| `care_instructions` (custom text) | Spot clean with a damp cloth. Air dry. |

Use sources that already contain data. To check the substitutions, paste a prompt into a rule under
**Catalog → AI Prompt Rules**, enter a real SKU in **Preview for SKU** and click **Preview Prompt**.
This shows the input to the model without calling it. Review generated copy before publishing,
especially HTML and character limits.

## 1. Product card

Target `short_description`. Start with a detailed description and keep one useful detail.

```text
Summarize {{description}} in one sentence of at most 18 words for a product card. Include {{name}} and the laptop size if given. Use only the supplied facts.
```

> The Alder Daypack has a padded sleeve for a 13-inch laptop.

## 2. Long description

Target `description`. Give the reader a use case and a concrete fit detail.

```text
Write 80 to 120 words about {{name}} for commuters. In the first paragraph, cover capacity and laptop fit. In the second, walk the reader through where to pack smaller items. Use only the facts in "{{short_description}}" and "{{features}}". Skip missing details. Return plain text.
```

> The navy Alder Daypack gives you 18 L of space for the things you carry to work each day. Slide your 13-inch laptop into the padded sleeve to keep it separate from the rest of your gear.
>
> Pack your water bottle in either of the two side pockets so you can reach it on the walk to the station. The zippered front pocket gives you a spot for your keys or travel pass. When you reach the ticket gate, you can get to your pass without opening the main compartment.

## 3. HTML specifications

Target `description` when the product page renders HTML.

```text
Extract the specifications from "{{short_description}}". Return only an HTML unordered list with one item per fact. Put the labels in strong tags. Omit unknown specifications and Markdown fences.
```

```html
<ul>
  <li><strong>Color</strong> Navy</li>
  <li><strong>Capacity</strong> 18 L</li>
  <li><strong>Laptop sleeve</strong> Padded, fits a 13-inch laptop</li>
</ul>
```

## 4. Search result title

Target `meta_title`. For all three metadata examples, clear any product field auto-generation
mask that already fills the target. By default, generation skips populated attributes.

```text
Start with {{name}} and append the capacity and color from "{{short_description}}" if available. Separate the name and details with a dash. Return one plain-text title under 60 characters.
```

> Alder Daypack – 18 L, Navy

## 5. Search result description

Target `meta_description`. Use specific features to distinguish similar products.

```text
Write one sentence of 120 to 155 characters for a search result. Mention {{name}} and highlight the storage options using only "{{description}}". Return the sentence without quotes.
```

> The navy Alder Daypack offers 18 L of space, a padded sleeve for a 13-inch laptop, two side pockets and a zippered front pocket.

## 6. Keyword list

Target `meta_keyword` (singular). Ask for a predictable delimiter.

```text
From "{{name}}" and "{{short_description}}", extract four distinct lowercase search phrases. Return one comma-separated line with no hashtags or final punctuation.
```

> alder daypack, navy daypack, 18 l daypack, 13-inch laptop sleeve

## 7. Compact variant label

Target a custom text attribute such as `variant_label`. Keep the SKU intact for lookup.

```text
Write a single label with the color and capacity from "{{short_description}}" followed by the exact SKU {{sku}} in parentheses. Omit missing details. Return only the label.
```

> Navy 18 L (ALD-18-NV)

## 8. Localized care instructions

Target a custom textarea such as `care_copy`. Replace `care_instructions` with the code of
your own source attribute.

```text
Translate the care instructions "{{care_instructions}}" into German. Use concise infinitive phrases, one instruction per line. Preserve the order and add no advice.
```

> Flecken mit einem feuchten Tuch entfernen.<br>
> An der Luft trocknen.
