var Zt=Object.defineProperty;var en=(t,a,i)=>a in t?Zt(t,a,{enumerable:!0,configurable:!0,writable:!0,value:i}):t[a]=i;var se=(t,a,i)=>en(t,typeof a!="symbol"?a+"":a,i);import{r as h,j as n,c as tn}from"./index-Bk8vT4bD.js";import{u as nn,A as an,m as bt,a as sn,b as ot}from"./arrow-up-CPkB0FwZ.js";import{S as on}from"./sparkles-CvoYp9px.js";import{c as Fe,X as Ut,C as ft,M as rn}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const Dt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};Dt.node;const ln=Fe(Dt),qt={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};qt.node;const cn=Fe(qt),Bt={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};Bt.node;const un=Fe(Bt),Wt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};Wt.node;const hn=Fe(Wt),Yt={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Yt.node;const vt=Fe(Yt),Gt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Gt.node;const dn=Fe(Gt),Kt={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Kt.node;const fn=Fe(Kt);function Xt(t){let a=t;return()=>{a=a+1831565813|0;let i=Math.imul(a^a>>>15,1|a);return i=i+Math.imul(i^i>>>7,61|i)^i,((i^i>>>14)>>>0)/4294967296}}const pn=t=>Math.min(1,Math.max(0,t));function pt(t,a,i){const c=pn((i-t)/(a-t));return c*c*(3-2*c)}function it(t,a,i){const c=Math.max(i-Math.abs(t-a),0)/i;return Math.max(t,a)+c*c*i*.25}function $t(t){const a=Math.hypot(t[0],t[1],t[2])||1;return[t[0]/a,t[1]/a,t[2]/a]}function Jt(t,a){const i=new Float32Array(t*3),c=new Float32Array(t*3);for(let d=0;d<t;d++){const[b,A]=a(d);i.set(b,d*3),c.set(A,d*3)}return{pos:i,nor:c}}const rt=1,mn=-1.1,tt=.05,mt=.16,Ze=-.1;function Ye(t){const a=(t-.5)/.5;let i=0,c=0;if(Math.abs(a)<1){const A=Math.sqrt(1-a*a);i=.37*A*(1+.3*a),c=.42*A*(1+.2*a)}let d=0,b=0;if(t<.3){const A=mt+(Ze-t)*1.9;d=-it(-it(mt,A,.16),-1,.3),b=mt+.14*pt(Ze,Ze-.5,t)}return{rx:it(i,d,.03),rz:it(c,b,.03),cz:-.03+.07*pt(-.1,.25,t),n:2+.6*pt(Ze-.05,Ze-.55,t)}}function et(t,a){const{rx:i,rz:c,cz:d,n:b}=Ye(t),A=Math.cos(a),r=Math.sin(a),T=2/b;return[i*Math.sign(A)*Math.abs(A)**T,t,d+c*Math.sign(r)*Math.abs(r)**T]}function gn(t){const a=Xt(7),i=600,c=(rt-mn)/i,d=new Float32Array(i);let b=0;for(let r=0;r<i;r++){const T=Ye(rt-r*c),R=Ye(rt-(r+1)*c),x=T.rx+T.rz+R.rx+R.rz,g=Math.hypot(c,(R.rx+R.rz-T.rx-T.rz)/2);b+=x*g,d[r]=b}const A=.004;return Jt(t,()=>{const r=a()*b;let T=0,R=i-1;for(;T<R;){const U=T+R>>1;d[U]<r?T=U+1:R=U}const x=rt-(T+a())*c,{rx:g,rz:H}=Ye(x),f=Math.max(g,H)||1;let u=0;for(let U=0;U<12;U++){u=a()*Math.PI*2;const G=Math.hypot(g*Math.sin(u),H*Math.cos(u));if(a()*f<=G)break}const C=et(x,u),v=et(x,u+A),S=et(x,u-A),M=et(x+A,u),D=et(x-A,u),X=[v[0]-S[0],v[1]-S[1],v[2]-S[2]],_=[M[0]-D[0],M[1]-D[1],M[2]-D[2]];let V=$t([X[1]*_[2]-X[2]*_[1],X[2]*_[0]-X[0]*_[2],X[0]*_[1]-X[1]*_[0]]);return C[0]*V[0]+(Math.max(0,x-.5)+.05)*V[1]+(C[2]-Ye(x).cz)*V[2]<0&&(V=[-V[0],-V[1],-V[2]]),C[1]+=tt,[C,V]})}const Ce={x:.15,y:tt+.47,halfWidth:.066,halfHeight:.02};function yn(t){const a=Xt(83);return Jt(t,i=>{const c=i%2===0?1:-1;let d=0,b=0;do d=a()*2-1,b=a()*2-1;while(Math.abs(b)>(1-d*d)**.7);const A=c*(Ce.x+d*Ce.halfWidth),r=Ce.y+b*Ce.halfHeight+.012*d,{rx:T,rz:R,cz:x,n:g}=Ye(r-tt),f=(1-Math.min(.999,Math.abs(A)/T)**g)**(1/g),u=x+R*f+.006;return[[A,r,u],$t([A/(T*T),0,R*f/(R*R)])]})}const xn=-.72,wn=1,bn=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${tt.toFixed(3)};
const float HUG_CUT = ${xn.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${Ce.x.toFixed(3)}, ${Ce.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${Ce.halfWidth.toFixed(3)}, ${Ce.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,vn=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,St={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},kt={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},jt={yaw:0,pitch:0,roll:0,follow:1};function At(t,a,i){const c=t.createShader(a);return c?(t.shaderSource(c,i),t.compileShader(c),t.getShaderParameter(c,t.COMPILE_STATUS)?c:null):null}const Be=(t,a,i)=>Math.min(i,Math.max(a,t));function Sn(t,{reduced:a,pointer:i,level:c,rig:d,mouth:b,density:A}){const r=t.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!r)return null;const T=At(r,r.VERTEX_SHADER,bn),R=At(r,r.FRAGMENT_SHADER,vn),x=r.createProgram();if(!T||!R||!x||(r.attachShader(x,T),r.attachShader(x,R),r.linkProgram(x),!r.getProgramParameter(x,r.LINK_STATUS)))return null;r.useProgram(x);const g=A??(window.innerWidth<640?3e4:7e4),H=2400,f=18e3,u=3600,C=5e3,v=2*(u+C),S=g+H+f+v,M=g+H+f,D=gn(g),X=yn(H),_={pos:new Float32Array(S*3),nor:new Float32Array(S*3)};_.pos.set(D.pos),_.pos.set(X.pos,g*3),_.nor.set(D.nor),_.nor.set(X.nor,g*3);for(let l=g+H;l<M;l++)_.pos[l*3+1]=tt+.86,_.nor[l*3+1]=1;const V=new Float32Array(S);V.fill(1,g,g+H),V.fill(2,g+H,M);const ee=new Float32Array(S*3);for(let l=0;l<2;l++){const y=M+l*(u+C);for(let P=0;P<u+C;P++){const j=y+P,L=P>=u;V[j]=L?4:3,ee[j*3]=L?(P-u+Math.random())/C:Math.random(),ee[j*3+1]=Math.random(),ee[j*3+2]=l;const I=Math.random()*Math.PI*2;_.nor[j*3]=Math.cos(I),_.nor[j*3+1]=Math.sin(I)}}const U=new Float32Array(S*3),G=new Float32Array(S*3),le=new Float32Array(S*3),m=new Float32Array(S),w=new Float32Array(S*3);for(let l=0;l<S;l++){m[l]=14+Math.random()*26;for(let y=0;y<3;y++)w[l*3+y]=Math.random()}if(G.set(_.nor),a)U.set(_.pos);else for(let l=0;l<S*3;l++)U[l]=(Math.random()-.5)*6;const E=(l,y,P,j=3)=>{const L=r.createBuffer(),I=r.getAttribLocation(x,l);return r.bindBuffer(r.ARRAY_BUFFER,L),r.bufferData(r.ARRAY_BUFFER,y,P),r.enableVertexAttribArray(I),r.vertexAttribPointer(I,j,r.FLOAT,!1,0,0),L},$=E("aPos",U,r.DYNAMIC_DRAW);E("aNor",G,r.STATIC_DRAW),E("aSeed",w,r.STATIC_DRAW),E("aKind",V,r.STATIC_DRAW,1),E("aArm",ee,r.STATIC_DRAW);const N=l=>r.getUniformLocation(x,l),Me=N("uCenter"),ke=N("uScale"),_e=N("uSize"),q=N("uTime"),Ge=N("uBody"),Ke=N("uHead"),He=N("uRoll"),ge=N("uPointer"),nt=N("uRipple"),ye=N("uLevel"),ut=N("uMouth"),Q=N("uHaloStyle"),B=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(N),je=N("uOcc"),ce=N("uOccOn"),Pe=N("uHug"),Xe=N("uHugOn"),xe=N("uHugFlow");let ze=0;const fe=N("uHugGain"),Ie=N("uPx"),ht=N("uDpr"),dt=N("uDensity"),K=Object.keys(St),at=K.map(l=>N(St[l])),Ne=K.map(()=>0);r.disable(r.DEPTH_TEST),r.enable(r.BLEND),r.blendFunc(r.ONE,r.ONE_MINUS_SRC_ALPHA),r.clearColor(0,0,0,0);let Le="idle",ue={width:0,height:0,cx:0,cy:0,unit:100},te=1,oe=0,ne=0,Oe=0,Ue=0,Ae=1,we=0,De=0,$e=0,Je=0,Ve=0,Qe=100,e=0,s=0;const o=l=>{const y=Math.exp(-l*7),P=_.pos;for(let pe=0;pe<S;pe++){const re=m[pe]*l;for(let he=pe*3,z=he+3;he<z;he++){const ae=(le[he]+(P[he]-U[he])*re)*y;le[he]=ae,U[he]+=ae*l}}const j=Math.min(1,l*2.6);K.forEach((pe,re)=>{Ne[re]+=((Le===pe?1:0)-Ne[re])*j});const L=kt[Le]??jt;ne+=(L.yaw-ne)*j,Oe+=(L.pitch-Oe)*j,Ue+=(L.roll-Ue)*j,Ae+=(L.follow-Ae)*j;const I=Le==="voice"?Be(c.current,0,1):0;s+=(I-s)*Math.min(1,l*(I>s?20:6));const{x:W,y:ie,on:Z}=i.current,me=t.getBoundingClientRect(),Y=(W-me.left-ue.cx)/ue.unit,qe=-(ie-me.top-ue.cy)/ue.unit;if(Ve+=((Z?1:0)-Ve)*Math.min(1,l*5),Z){const pe=Math.min(1,l*12);$e+=(Y-$e)*pe,Je+=(qe-Je)*pe}const Ee=Math.min(1,l*3);we+=((Z?Be(Y/3.5,-1,1):0)-we)*Ee,De+=((Z?Be(-qe/3,-1,1):0)-De)*Ee,Qe+=l},p=()=>{const l=d==null?void 0:d.current;l&&(ue.cx=l.x,ue.cy=l.y,ue.unit=Math.max(1,l.u));const{width:y,height:P,cx:j,cy:L,unit:I}=ue;r.uniform2f(Me,j/y*2-1,1-L/P*2),r.uniform2f(ke,I*2/y,I*2/P),r.uniform1f(_e,Math.max(1,I*.0052)*te),r.uniform1f(Ie,1/I),r.uniform1f(ht,te),r.uniform1f(dt,Be((I/150)**.9,.16,1));const W=Z=>(Z-j)/I,ie=Z=>-(Z-L)/I;if(!l){for(const Z of B)r.uniform4f(Z,0,0,0,0);r.uniform2f(ce,0,0),r.uniform3f(Xe,0,0,0),r.uniform3f(xe,0,0,14/I);return}["r","l"].forEach((Z,me)=>{const Y=qe=>l[Z+qe]??0;r.uniform4f(B[me],W(Y("Hx")),ie(Y("Hy")),Y("Reach"),Y("Bend")),r.uniform4f(B[2+me],W(Y("Ex")),ie(Y("Ey")),Y("Line"),Y("Ring")),r.uniform4f(B[4+me],Y("Dust"),Y("Warm"),Y("Occlude"),0),r.uniform4f(B[6+me],W(Y("RectL")),ie(Y("RectT")),W(Y("RectR")),ie(Y("RectB")))}),r.uniform4f(je,W(l.occL),ie(l.occT),W(l.occR),ie(l.occB)),r.uniform2f(ce,l.occOn,l.occInset/I),r.uniform4f(Pe,W(l.hugL),ie(l.hugT),W(l.hugR),ie(l.hugB)),r.uniform3f(Xe,l.hug,l.hugScan,ie(l.hugScanY)),r.uniform3f(xe,l.hugFlow??0,ze,(l.hugRad??14)/I),r.uniform1f(fe,wn)},k=()=>{if(!ue.width)return;r.clear(r.COLOR_BUFFER_BIT),p(),r.uniform1f(q,oe);const l=d==null?void 0:d.current;r.uniform2f(Ke,ne+we*.5*Ae+((l==null?void 0:l.yaw)??0),Oe+De*.24*Ae+((l==null?void 0:l.pitch)??0)),r.uniform2f(Ge,we*.12*Ae+Math.sin(oe*.4)*.05,De*.05*Ae+Math.sin(oe*.31)*.02),r.uniform1f(He,Ue+((l==null?void 0:l.roll)??0)),r.uniform1f(ye,s);const y=b==null?void 0:b.current;r.uniform2f(ut,y?Be(y.open,0,1):-1,y?y.wide:1),r.uniform3f(ge,$e,Je,Ve),r.uniform2f(nt,Qe,e),at.forEach((P,j)=>r.uniform1f(P,Ne[j])),r.bindBuffer(r.ARRAY_BUFFER,$),r.bufferSubData(r.ARRAY_BUFFER,0,U),r.drawArrays(r.POINTS,0,S)};let O=0,F=0;const J=l=>{var P;const y=Math.min(.033,(l-F)/1e3);F=l,oe+=y,ze+=y*Be(((P=d==null?void 0:d.current)==null?void 0:P.hugFlow)??0,0,1),o(y),k(),O=requestAnimationFrame(J)},be=()=>{O||a||(F=performance.now(),O=requestAnimationFrame(J))},Te=()=>{cancelAnimationFrame(O),O=0},ve=new IntersectionObserver(([l])=>l.isIntersecting?be():Te());return ve.observe(t),{setState(l){if(Le=l,!a)return;K.forEach((P,j)=>Ne[j]=l===P?1:0);const y=kt[l]??jt;ne=y.yaw,Oe=y.pitch,Ue=y.roll,k()},setHaloStyle(l){r.uniform1f(Q,l),a&&k()},ripple(l){a||(Qe=0,e=l)},refresh(){k()},pulse(){if(a)return;const l=_.nor;for(let y=0;y<S;y++){const P=.5+Math.random()*1.1;for(let j=y*3,L=j+3;j<L;j++)le[j]+=l[j]*P}},setFrame(l,y,P,j,L){te=Math.min(window.devicePixelRatio||1,2);const I=Math.max(1,Math.round(l*te)),W=Math.max(1,Math.round(y*te));(t.width!==I||t.height!==W)&&(t.width=I,t.height=W,r.viewport(0,0,I,W)),ue={width:l,height:y,cx:P,cy:j,unit:L},a&&k()},destroy(){Te(),ve.disconnect()}}}const Vt="(prefers-reduced-motion: reduce)";function kn(t){const a=window.matchMedia(Vt);return a.addEventListener("change",t),()=>a.removeEventListener("change",t)}function jn(){return h.useSyncExternalStore(kn,()=>window.matchMedia(Vt).matches,()=>!1)}const An=2.25;function Tn({state:t="idle",level:a,levelRef:i,followCursor:c=!0,className:d,density:b}){const A=h.useRef(null),r=h.useRef(null),T=h.useRef(null),R=h.useRef({x:0,y:0,on:!1}),x=h.useRef(0),g=jn();h.useEffect(()=>{const f=A.current,u=r.current;if(!f||!u)return;const C=Sn(f,{reduced:g,pointer:R,level:x,density:b});if(!C)return;T.current=C,C.setState(t);const v=()=>{const M=f.getBoundingClientRect(),D=u.getBoundingClientRect();!M.width||!M.height||C.setFrame(M.width,M.height,D.left-M.left+D.width/2,D.top-M.top+D.height/2,D.height/An)},S=new ResizeObserver(v);return S.observe(f),S.observe(u),v(),()=>{S.disconnect(),C.destroy(),T.current=null}},[g,b]),h.useEffect(()=>{var f;(f=T.current)==null||f.setState(t)},[t,g]),h.useEffect(()=>{if(t!=="voice"){x.current=0;return}if(i){let v=0;const S=()=>{x.current=Math.max(0,Math.min(1,i.current||0)),v=requestAnimationFrame(S)};return v=requestAnimationFrame(S),()=>cancelAnimationFrame(v)}if(a!==void 0){x.current=a;return}let f=0;const u=performance.now(),C=v=>{const S=(v-u)/1e3,M=Math.max(0,Math.sin(S*1.3))**.4,D=.5+.5*Math.sin(S*17+Math.sin(S*5.3)*2);x.current=.12+.55*M*D,f=requestAnimationFrame(C)};return f=requestAnimationFrame(C),()=>cancelAnimationFrame(f)},[t,a,i]);const H=c&&t==="idle";return h.useEffect(()=>{H||(R.current={...R.current,on:!1})},[H]),n.jsx("div",{className:`overflow-hidden bg-black ${d??"relative h-[560px] w-full"}`,onPointerMove:f=>{f.pointerType!=="touch"&&(R.current={x:f.clientX,y:f.clientY,on:H})},onPointerLeave:()=>{R.current={...R.current,on:!1}},children:n.jsxs("div",{className:"relative h-full w-full",children:[n.jsx("canvas",{ref:A,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),n.jsx("div",{className:"absolute inset-0 grid place-items-center",children:n.jsx("div",{ref:r,className:"h-[80%] w-full"})})]})})}function wt(t){return t.replace(/\*\*|__|[`#>]/g,"").replace(/^\s*[-•*]\s+/gm,"").replace(/[ \t]+/g," ")}function En(t){return wt(t).replace(/https?:\/\/\S+/g,"").replace(/\s[—–]\s/g,", ").replace(/\s+/g," ").trim()}let lt=null;function Rn(){if(lt)return lt;const t=800,a=new ArrayBuffer(44+t*2),i=new DataView(a),c=(d,b)=>{for(let A=0;A<b.length;A++)i.setUint8(d+A,b.charCodeAt(A))};return c(0,"RIFF"),i.setUint32(4,36+t*2,!0),c(8,"WAVE"),c(12,"fmt "),i.setUint32(16,16,!0),i.setUint16(20,1,!0),i.setUint16(22,1,!0),i.setUint32(24,8e3,!0),i.setUint32(28,16e3,!0),i.setUint16(32,2,!0),i.setUint16(34,16,!0),c(36,"data"),i.setUint32(40,t*2,!0),lt=URL.createObjectURL(new Blob([a],{type:"audio/wav"})),lt}class Cn{constructor(a){se(this,"ctx",null);se(this,"analyser",null);se(this,"element",null);se(this,"source",null);se(this,"queue",[]);se(this,"pending","");se(this,"spoken","");se(this,"playing",!1);se(this,"ended",!0);se(this,"gen",0);se(this,"frame",0);se(this,"sentences",0);se(this,"held","");se(this,"aborts",new Set);this.o=a}get busy(){return this.playing||this.queue.length>0}unlock(){try{const a=window.AudioContext||window.webkitAudioContext;if(!this.ctx&&a&&(this.ctx=new a,this.analyser=this.ctx.createAnalyser(),this.analyser.fftSize=512,this.analyser.connect(this.ctx.destination)),this.ctx&&this.ctx.state!=="running"&&this.ctx.resume().catch(()=>{}),this.ctx){const i=this.ctx.createBufferSource();i.buffer=this.ctx.createBuffer(1,1,22050),i.connect(this.ctx.destination),i.start(0)}}catch{}try{this.element||(this.element=new Audio),this.element.paused&&!this.playing&&(this.element.src=Rn(),this.element.play().catch(()=>{}))}catch{}}begin(){this.stop(!0),this.ended=!1}push(a){this.pending+=a,this.cut(!1)}finish(){this.cut(!0),this.ended=!0,this.busy||this.idle()}say(a){this.begin(),this.push(a),this.finish()}stop(a=!0){var i,c;this.gen++,cancelAnimationFrame(this.frame);try{(i=this.source)==null||i.stop()}catch{}this.source=null,this.element&&!this.element.paused&&this.element.pause();try{(c=window.speechSynthesis)==null||c.cancel()}catch{}this.queue=[],this.pending="",this.held="",this.sentences=0,this.aborts.forEach(d=>d.abort()),this.aborts.clear(),this.spoken="",this.playing=!1,this.ended=!0,this.o.level.current=0,this.o.onCaption(null),a&&this.o.onSpeaking(!1)}idle(){this.o.level.current=0,this.o.onCaption(null),this.o.onSpeaking(!1)}cut(a){for(;;){const i=/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending);if(!i)break;const c=i.index+(i[1]?i[1].length:0),d=this.pending.slice(0,c);if(i[1]==="."&&/\b(e\.g|i\.e|vs|Dr|Mr|Mrs|Ms|St|No|approx|etc)$/i.test(d)&&!/([.!?…]+["'”’)\]]*)(\s+)|\n+/.exec(this.pending.slice(i.index+i[0].length))&&!a)break;this.pending=this.pending.slice(i.index+i[0].length),this.gather(d)}if(this.pending.length>200){const i=Math.max(this.pending.lastIndexOf(", ",200),this.pending.lastIndexOf("; ",200));i>40&&(this.gather(this.pending.slice(0,i+1)),this.pending=this.pending.slice(i+2))}a&&(this.pending.trim()&&(this.held=(this.held+" "+this.pending).trim()),this.pending="",this.held&&(this.enqueue(this.held),this.held=""))}gather(a){if(a=a.replace(/^\s*[-•*]\s+/,"").replace(/^\s*\d+[.)]\s+/,""),!!a.trim()){if(this.sentences++,this.sentences===1){this.enqueue(a);return}this.held=(this.held+" "+a).trim(),(this.held.length>=140||!this.playing)&&(this.enqueue(this.held),this.held="")}}enqueue(a){const i=wt(a).replace(/\s+/g," ").trim(),c=En(a);i&&(this.queue.push({display:i,speech:c,sound:c&&/[a-z0-9]/i.test(c)?this.fetch(c):Promise.resolve(null)}),this.pump())}async fetch(a){if(!this.o.server||!this.o.speakUrl)return null;const i=this.gen,c=new AbortController;this.aborts.add(c);try{const d=await fetch(this.o.speakUrl,{signal:c.signal,method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":this.o.csrf(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:a})});if(d.status!==200||i!==this.gen)return null;const b=await d.arrayBuffer();if(this.ctx)try{return{buffer:await this.ctx.decodeAudioData(b.slice(0))}}catch{}return{url:URL.createObjectURL(new Blob([b],{type:"audio/mpeg"}))}}catch{return null}finally{this.aborts.delete(c)}}async pump(){if(this.playing)return;const a=this.queue.shift();if(!a){this.ended&&this.idle();return}this.playing=!0,this.o.onSpeaking(!0);const i=this.gen,c=await a.sound;if(i!==this.gen)return;const d=a.display.split(" "),b=d.map(g=>g.length+2),A=b.reduce((g,H)=>g+H,0),r=g=>{let H=0,f=0;for(const u of b){if(H>g*A)break;H+=u,f++}f=Math.max(1,Math.min(d.length,f)),this.o.onCaption({words:d,shown:f}),this.o.onProgress((this.spoken+" "+d.slice(0,f).join(" ")).trim())},T=()=>{i===this.gen&&(cancelAnimationFrame(this.frame),this.spoken=(this.spoken+" "+a.display).trim(),this.o.onProgress(this.spoken),this.source=null,this.playing=!1,this.o.level.current=0,this.pump())},R=new Uint8Array(256),x=(g,H)=>{const f=()=>{if(i===this.gen){if(r(Math.min(1,g())),H&&this.analyser){this.analyser.getByteTimeDomainData(R);let u=0;for(const C of R){const v=(C-128)/128;u+=v*v}this.o.level.current=Math.min(1,Math.sqrt(u/R.length)*4)}else{const u=performance.now()/1e3;this.o.level.current=.35+.25*Math.abs(Math.sin(u*7.3))*Math.abs(Math.sin(u*2.1))}this.frame=requestAnimationFrame(f)}};f()};try{if(c&&"buffer"in c&&this.ctx&&this.analyser&&(this.ctx.state!=="running"&&await this.ctx.resume().catch(()=>{}),this.ctx.state==="running")){const f=this.ctx.createBufferSource();f.buffer=c.buffer,f.connect(this.analyser);const u=this.ctx.currentTime;f.onended=T,this.source=f,f.start(),x(()=>(this.ctx.currentTime-u)/Math.max(.2,c.buffer.duration),!0);return}if(c&&"url"in c){const f=this.element??(this.element=new Audio);f.src=c.url,f.onended=()=>{URL.revokeObjectURL(c.url),T()},f.onerror=T,await f.play(),x(()=>f.duration?f.currentTime/f.duration:0,!1);return}if(a.speech&&window.speechSynthesis){const f=new SpeechSynthesisUtterance(a.speech);f.rate=1.04;const u=window.speechSynthesis.getVoices().find(M=>/en[-_]US/i.test(M.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(M.name));u&&(f.voice=u);const C=performance.now();let v=0;f.onboundary=M=>{v=M.charIndex},f.onend=T,f.onerror=T,window.speechSynthesis.speak(f);const S=Math.max(.6,a.speech.length/15);x(()=>Math.max(v/a.speech.length,(performance.now()-C)/1e3/S),!1);return}const g=performance.now(),H=Math.max(.6,a.display.length/18);x(()=>(performance.now()-g)/1e3/H,!1),setTimeout(T,H*1e3)}catch{T()}}}const gt="ws-agent-open",Tt="ws-agent-convo",yt="ws-agent-nav",Et=/^(ok(ay)?[, ]*)?(stop( listening)?|that'?s (all|it)|thanks?( you)?,? that'?s (all|it)|bye|goodbye|never ?mind|we'?re done)[.! ]*$/i,Rt="ws-agent-thread",xt="ws-agent-last",We=()=>{var t;return((t=document.querySelector('meta[name="csrf-token"]'))==null?void 0:t.content)??""},de=()=>Math.random().toString(36).slice(2,10),ct=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,Ct="ws-jarvis-voice",Mt=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),Ht=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var It;const Pt=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((It=navigator.mediaDevices)!=null&&It.getUserMedia),Mn="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",Hn="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",zt="I couldn't find a microphone on this device.",Pn={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function Nt(t,a){const i=await fetch(t,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":We(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(a)}),c=await i.json().catch(()=>({}));if(i.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!i.ok&&!c.reply)throw new Error(c.message||"Something went wrong. Try again.");return c}function Lt(t){return t.slice(-14).map(a=>{if(a.from==="me")return{role:"user",content:a.text};const i=a.type==="action"?`[card: ${a.proposal.title}${a.proposal.lead?" · "+a.proposal.lead:""}${a.done?a.done.ok?" — confirmed and saved":" — cancelled":" — waiting for confirm"}]`:a.type==="draft"?`[email draft to ${a.draft.to_name||a.draft.lead}: ${a.draft.subject}]`:a.type==="brief"?a.sections.map(c=>c.title+": "+c.items.map(d=>d.title).join("; ")).join(`
`):"";return{role:"assistant",content:[a.text,i].filter(Boolean).join(`
`).slice(0,1500)}}).filter(a=>a.content.trim())}const zn={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function Nn({config:t}){const[a,i]=h.useState(()=>{try{return sessionStorage.getItem(gt)==="1"}catch{return!1}}),[c,d]=h.useState(()=>{try{return sessionStorage.getItem(Tt)==="1"}catch{return!1}}),b=h.useRef(c),A=h.useRef(null),[r,T]=h.useState(!1),[R,x]=h.useState(""),[g,H]=h.useState(!1),[f,u]=h.useState("idle"),[C,v]=h.useState(()=>{try{return JSON.parse(sessionStorage.getItem(Rt)||"[]")}catch{return[]}}),S=h.useRef([]);S.current=C;const M=h.useRef(0),[D,X]=h.useState(null),[_,V]=h.useState(!1),[ee,U]=h.useState(null),G=h.useRef(null),[le,m]=h.useState([]),w=h.useRef([]),E=h.useRef(new Set),$=h.useRef(0),N=h.useRef(0),Me=h.useRef(null),ke=h.useRef(null),_e=h.useCallback(e=>{const s=e.toLowerCase(),o=w.current.filter(p=>!E.current.has(p.kind+p.name)&&p.name.length>3&&s.includes(p.name.toLowerCase()));o.length&&(o.forEach(p=>E.current.add(p.kind+p.name)),m(p=>[...p,...o].slice(-4)))},[]),q=h.useRef(null);!q.current&&typeof window<"u"&&(q.current=new Cn({speakUrl:t.speakUrl,server:!!(t.speakUrl&&t.voice),csrf:We,level:M,onCaption:e=>{e&&X(e)},onProgress:e=>{G.current&&U({id:G.current,text:e}),_e(e)},onSpeaking:e=>{if(V(e),e){u("speaking");return}G.current=null,U(null),u(s=>s==="speaking"?"idle":s),ke.current&&clearTimeout(ke.current),ke.current=setTimeout(()=>X(null),2500)}}));const Ge=h.useRef(new Map),Ke=h.useRef(null),He=h.useRef(null),ge=h.useRef(null),nt=nn(),[ye,ut]=h.useState(()=>{try{return localStorage.getItem(Ct)!=="0"}catch{return!0}}),[Q,B]=h.useState("off"),je=Q==="listening"||Q==="asking",ce=h.useRef(null),Pe=h.useRef(null),Xe=!!t.transcribeUrl&&Pt&&(Ht||!ct),xe=Xe||!!ct;h.useRef(null);const ze=h.useRef(!1),fe=h.useCallback(()=>{var e,s;(e=q.current)!=null&&e.busy&&(N.current=$.current),(s=q.current)==null||s.stop()},[]),Ie=h.useCallback(e=>{var s;e.trim()&&((s=q.current)==null||s.say(e))},[]),ht=()=>{var e;(e=q.current)==null||e.unlock(),ut(s=>{const o=!s;try{localStorage.setItem(Ct,o?"1":"0")}catch{}return o||(fe(),u("idle")),o})},dt=()=>{var e;(e=q.current)==null||e.unlock(),i(!0)};h.useEffect(()=>{try{sessionStorage.setItem(Rt,JSON.stringify(C.slice(-30)))}catch{}},[C]),h.useEffect(()=>{try{sessionStorage.setItem(gt,a?"1":"0")}catch{}a||d(!1)},[a]),h.useEffect(()=>{b.current=c;try{sessionStorage.setItem(Tt,c?"1":"0")}catch{}},[c]),h.useEffect(()=>{var e;(e=Ke.current)==null||e.scrollTo({top:Ke.current.scrollHeight,behavior:nt?"auto":"smooth"})},[C,g,nt]),h.useEffect(()=>{const e=o=>{var p,k;(o.metaKey||o.ctrlKey)&&!o.shiftKey&&o.key.toLowerCase()==="j"?(o.preventDefault(),(p=q.current)==null||p.unlock(),i(O=>!O)):o.key==="Escape"&&a&&(d(!1),(k=q.current)!=null&&k.busy?fe():ce.current||Pe.current?ne(!0):i(!1))};window.addEventListener("keydown",e);const s=()=>{var o;(o=q.current)==null||o.unlock(),i(!0)};return window.addEventListener("ws-agent-open",s),()=>{window.removeEventListener("keydown",e),window.removeEventListener("ws-agent-open",s)}},[a]),h.useEffect(()=>{if(a){T(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var e;return(e=He.current)==null?void 0:e.focus()})}else fe(),ne(!0)},[a,fe]);const K=(e,s)=>{ge.current&&clearTimeout(ge.current),u(e),ge.current=setTimeout(()=>u("idle"),s)},at=(e,s)=>{const o={id:de(),from:"agent",text:String(e.reply||"")},p=e.type==="brief"?{...o,type:"brief",sections:e.sections||[]}:e.type==="draft"?{...o,type:"draft",draft:e.draft}:e.type==="task"?{...o,type:"task",task:e.task}:e.type==="action"&&e.proposal?{...o,type:"action",proposal:e.proposal}:{...o,type:e.type==="error"?"error":"answer"};v(k=>[...k,p]),s&&e.type!=="error"&&p.text?Ie(p.text):K(e.type==="error"?"error":"speaking",e.type==="error"?2600:2e3)},Ne=e=>{const s=(Array.isArray(e)?e:[]).find(o=>(o==null?void 0:o.type)==="navigate");if(s!=null&&s.url){try{const o=new URL(s.url,location.origin);if(o.origin!==location.origin)return;A.current=o.href}catch{return}v(o=>[...o,{id:de(),from:"agent",type:"answer",text:"Opening "+(s.label||"that page")+"…"}])}},Le=(e,s)=>(Array.isArray(e)?e:[]).filter(o=>(o==null?void 0:o.type)!=="navigate").map(o=>o.type==="action"&&o.proposal?{id:de(),from:"agent",type:"action",text:"",proposal:o.proposal,group:s}:o.type==="draft"&&o.draft?{id:de(),from:"agent",type:"draft",text:"",draft:o.draft}:{id:de(),from:"agent",type:"brief",text:"",sections:o.sections||[]}),ue=(e,s)=>{const o=wt(s).replace(/\s+/g," ").trim();G.current=e,U({id:e,text:o});const p=o.split(" ").slice(-14);o&&X({words:p,shown:p.length}),_e(o)},te=async(e,s="ask")=>{var F,J,be,Te,ve,l;const o=e.trim();if(s==="ask"&&!o)return;(F=Me.current)==null||F.abort(),Me.current=null;const p=++$.current;(J=q.current)==null||J.stop(),(be=q.current)==null||be.unlock();const k=ye||ze.current;ze.current=!1;const O=()=>k&&N.current!==p;w.current=[],E.current=new Set,m([]),X(null);try{sessionStorage.setItem(xt,String(Date.now()))}catch{}v(y=>[...y,{id:de(),from:"me",text:s==="brief"?"Give me a few ideas":o}]),x(""),H(!0),ge.current&&clearTimeout(ge.current),u(s==="brief"||/attention|brief|focus|today|priorit|ideas/i.test(o)?"analyse":/email|draft|write/i.test(o)?"review":"thinking");try{if(!(s==="ask"&&!!t.streamUrl&&typeof ReadableStream<"u"&&typeof TextDecoder<"u")){const z=s==="brief"?await Nt(t.briefUrl,{}):await Nt(t.askUrl,{message:o,history:Lt(S.current),page:{path:location.pathname,title:document.title}});if(p!==$.current)return;if(z.type==="agent"){w.current=Array.isArray(z.records)?z.records:[];const ae=de();v(Re=>[...Re,{id:ae,from:"agent",type:"answer",text:String(z.reply||""),steps:z.steps||[]},...Le(z.cards,ae)]),Ne(z.cards),k&&z.reply?(G.current=ae,Ie(String(z.reply))):(_e(String(z.reply||"")),K("speaking",2e3))}else at(z,k);return}const P=new AbortController;Me.current=P;const j=await fetch(t.streamUrl,{method:"POST",credentials:"same-origin",signal:P.signal,headers:{Accept:"text/event-stream","Content-Type":"application/json","X-CSRF-TOKEN":We(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({message:o,history:Lt(S.current),page:{path:location.pathname,title:document.title}})});if(j.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!j.ok||!j.body){const z=await j.json().catch(()=>({}));throw new Error(z.message||"Something went wrong. Try again.")}const L=de();let I="",W=!1,ie=!1,Z=[],me=null;k&&((Te=q.current)==null||Te.begin());const Y=j.body.getReader(),qe=new TextDecoder;let Ee="";const pe=z=>{var ae,Re,st;if(z.t==="step"){if(Z=[...Z,String(z.text)],u("analyse"),O()&&!W&&!ie){ie=!0;const Se=String(z.text);(ae=q.current)==null||ae.push((/deal/i.test(Se)?"Let me pull up your deals.":/task/i.test(Se)?"Checking your tasks.":/web/i.test(Se)?"Let me look that up online.":/report/i.test(Se)?"Let me run the numbers.":"Let me look that up.")+" ")}return}if(z.t==="records"){w.current=z.records||[];return}if(z.t==="reset"){I="",O()&&((Re=q.current)==null||Re.begin()),W&&U({id:L,text:""});return}if(z.t==="done"){me=z;return}z.t==="text"&&(W||(W=!0,G.current=L,U({id:L,text:""}),v(Se=>[...Se,{id:L,from:"agent",type:"answer",text:"",steps:Z}]),u("speaking")),I+=String(z.text),O()?(st=q.current)==null||st.push(String(z.text)):ue(L,I))};for(;;){const{value:z,done:ae}=await Y.read();if(p!==$.current){Y.cancel().catch(()=>{});return}if(ae)break;Ee+=qe.decode(z,{stream:!0});let Re;for(;(Re=Ee.indexOf(`

`))>=0;){const st=Ee.slice(0,Re);Ee=Ee.slice(Re+2);const Se=st.split(`
`).find(Qt=>Qt.startsWith("data:"));if(Se)try{pe(JSON.parse(Se.slice(5)))}catch{}}}const re=me;if(!re)throw new Error("The answer was cut off. Try again.");if(re.type!=="agent"){W&&v(z=>z.filter(ae=>ae.id!==L)),G.current=null,U(null),at(re,O());return}w.current=re.records||w.current;const he=String(re.reply||"");v(z=>[...z.filter(ae=>ae.id!==L),{id:L,from:"agent",type:"answer",text:he,steps:re.steps||Z},...Le(re.cards,L)]),Ne(re.cards),O()?W?(l=q.current)==null||l.finish():(G.current=L,(ve=q.current)==null||ve.say(he)):(_e(he),G.current=null,U(null),ke.current&&clearTimeout(ke.current),ke.current=setTimeout(()=>X(null),4e3),K("speaking",1500))}catch(y){if(p!==$.current||(y==null?void 0:y.name)==="AbortError")return;G.current=null,U(null),v(P=>[...P,{id:de(),from:"agent",type:"error",text:y instanceof Error?y.message:"Something went wrong."}]),K("error",2600)}finally{p===$.current&&(H(!1),Me.current=null)}};h.useEffect(()=>{if(!a)return;let e=0;try{e=Number(sessionStorage.getItem(xt)||0)}catch{}if(S.current.length&&Date.now()-e<2*3600*1e3)return;try{sessionStorage.setItem(xt,String(Date.now()))}catch{}const s=t.userName.split(" ")[0]||"there",o=new Date().getHours(),k=`${o<5?`Hey ${s}, burning the midnight oil?`:o<12?`Good morning, ${s}! How's it going?`:o<18?`Hey ${s}, how's it going?`:`Good evening, ${s}! How's your day been?`} What can I help you with today, or want a few ideas?`,O=de();v(F=>[...F,{id:O,from:"agent",type:"answer",text:k}]),ye?(G.current=O,Ie(k)):K("speaking",1600)},[a]);const oe=(e,s="error")=>v(o=>[...o,{id:de(),from:"agent",type:s,text:e}]),ne=(e=!1)=>{var o;const s=Pe.current;if(s){if(s.timers.forEach(p=>clearTimeout(p)),e&&(s.rec.ondataavailable=null),s.rec.state!=="inactive")try{s.rec.stop()}catch{}s.stream.getTracks().forEach(p=>p.stop()),(o=s.ctx)==null||o.close().catch(()=>{}),Pe.current=null,e&&(B("off"),u("idle"))}if(ce.current){const p=ce.current;ce.current=null;try{e?p.abort():p.stop()}catch{}e&&(B("off"),u("idle"))}},Oe=()=>{d(!1),ne(!0),B("blocked"),oe(Ht?Mn:Hn),K("error",2600),setTimeout(()=>B(e=>e==="blocked"?"off":e),6e3)},Ue=async e=>{if(!e.size){B("off"),u("idle");return}B("transcribing"),u("thinking");try{const s=new FormData,o=e.type.includes("webm")?"webm":e.type.includes("ogg")?"ogg":"m4a";s.append("audio",e,"jarvis."+o),s.append("language",(navigator.language||"en").slice(0,2));const p=await fetch(t.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":We(),"X-Requested-With":"XMLHttpRequest"},body:s}),k=await p.json().catch(()=>({}));if(B("off"),!p.ok){oe(k.message||"I couldn't make out the recording. Try again, or type it."),K("error",2600);return}const O=String(k.text||"").trim();if(!O){if(b.current){d(!1),u("idle");return}oe("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),u("idle");return}if(Et.test(O)){d(!1),u("idle");return}ze.current=!0,te(O)}catch{B("off"),oe("I couldn't reach the server to transcribe that. Check the connection and try again."),K("error",2600)}},Ae=async()=>{B("asking"),u("voice");let e;try{e=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(F){const J=F==null?void 0:F.name;J==="NotAllowedError"||J==="SecurityError"?Oe():(B("off"),oe(J==="NotFoundError"?zt:"The microphone didn't start. Close other apps using it and try again."),K("error",2600));return}const s=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(F=>{var J;return(J=MediaRecorder.isTypeSupported)==null?void 0:J.call(MediaRecorder,F)});let o;try{o=s?new MediaRecorder(e,{mimeType:s}):new MediaRecorder(e)}catch{e.getTracks().forEach(F=>F.stop()),B("off"),oe("This browser can't record audio. Type your message instead."),K("error",2600);return}const p=[];o.ondataavailable=F=>{var J;(J=F.data)!=null&&J.size&&p.push(F.data)},o.onstop=()=>{o.ondataavailable&&Ue(new Blob(p,{type:o.mimeType||s||"audio/mp4"}))};const k=[window.setTimeout(()=>ne(),3e4)],O={rec:o,stream:e,timers:k};Pe.current=O;try{const F=window.AudioContext||window.webkitAudioContext,J=new F;O.ctx=J;const be=J.createAnalyser();be.fftSize=1024,J.createMediaStreamSource(e).connect(be);const Te=new Uint8Array(be.fftSize);let ve=!1,l=0;const y=()=>{if(Pe.current!==O)return;be.getByteTimeDomainData(Te);let P=0;for(const L of Te)P=Math.max(P,Math.abs(L-128));M.current=Math.min(1,P/50);const j=performance.now();if(P>18)ve=!0,l=j;else if(ve&&j-l>1600){M.current=0,ne();return}else if(!ve&&b.current&&j-l>8e3){M.current=0,d(!1),ne(!0);return}k.push(window.setTimeout(y,120))};l=performance.now(),y()}catch{}o.start(),B("listening")},we=()=>{var p;if(Q==="transcribing"||Q==="asking")return;if(je){ne();return}if((p=q.current)==null||p.unlock(),fe(),d(!0),Xe){Ae();return}if(!ct)return;const e=new ct;e.lang=navigator.language||"en-US",e.interimResults=!0,e.continuous=!1;let s="",o=!1;e.onresult=k=>{s=Array.from(k.results).map(O=>{var F;return((F=O[0])==null?void 0:F.transcript)??""}).join(" ").trim(),x(s)},e.onerror=k=>{if(o=!0,ce.current=null,k.error==="not-allowed"||k.error==="service-not-allowed"){Oe();return}B("off"),u("idle"),k.error==="audio-capture"?oe(zt):k.error==="network"&&oe("Speech recognition needs a connection. Try again, or type it.")},e.onend=()=>{if(ce.current=null,!o){if(B("off"),s&&Et.test(s.trim())){d(!1),x(""),u("idle");return}s?(ze.current=!0,te(s)):(d(!1),u("idle"))}},ce.current=e,B("listening"),u("voice"),window.setTimeout(()=>{if(ce.current===e&&!s){o=!0;const k=b.current;if(d(!1),ne(!0),k)return;oe(t.transcribeUrl&&Pt?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer")}},12e3);try{e.start()}catch{ce.current=null,B("off"),u("idle")}};h.useEffect(()=>{if(!a||g||_||Q!=="off")return;if(A.current){const s=A.current;A.current=null;const o=window.setTimeout(()=>{try{sessionStorage.setItem(gt,"1"),sessionStorage.setItem(yt,"1")}catch{}location.href=s},500);return()=>window.clearTimeout(o)}if(!c||!xe)return;const e=window.setTimeout(()=>{var s;b.current&&!((s=q.current)!=null&&s.busy)&&we()},650);return()=>window.clearTimeout(e)},[a,g,_,Q,c,C.length]),h.useEffect(()=>{let e=!1;try{e=sessionStorage.getItem(yt)==="1",sessionStorage.removeItem(yt)}catch{}e&&u("listening")},[]);const De=e=>{x(e),b.current&&(d(!1),ne(!0)),!g&&(ge.current&&clearTimeout(ge.current),u(e.trim()?"listening":"idle"))},$e=async(e,s)=>{var o;if(!t.actUrl)return"Changes aren't available here.";u("thinking");try{const p=await fetch(t.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":We(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:e.proposal.action,organization_id:e.proposal.organization_id,fields:s})}),k=await p.json().catch(()=>({}));return p.ok?(v(O=>O.map(F=>F.id===e.id?{...F,done:{ok:!0,message:k.message,url:k.url}}:F)),K("speaking",1800),ye&&Ie(k.message),null):(K("error",2400),(k.errors?(o=Object.values(k.errors)[0])==null?void 0:o[0]:null)||k.message||"That didn't save. Check the details and try again.")}catch{return K("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},Je=async e=>{try{if(!(await fetch(t.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":We(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:e.task.title,due:e.task.due,organization_id:e.task.organization_id})})).ok)throw new Error;v(o=>o.map(p=>p.id===e.id?{...p,done:"added"}:p)),K("speaking",1200)}catch{v(s=>[...s,{id:de(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),K("error",2600)}},Ve=e=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(e.lead_url,location.origin).pathname,to:e.to,subject:e.subject,body:e.body}))}catch{}location.assign(e.lead_url+"#agent-draft")},Qe=[{label:"Give me ideas",act:()=>te("","brief")},{label:"Draft a follow-up email…",act:()=>{var e;x("Draft a follow-up email to "),(e=He.current)==null||e.focus()}},{label:"Which deals went quiet?",act:()=>te("Which deals went quiet this week?")},...t.aiReady?[{label:"Revive my hottest quiet deals",act:()=>te("Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.")}]:[],{label:"Log a call…",act:()=>{var e;x("Log a call with "),(e=He.current)==null||e.focus()}},{label:"Remind me to…",act:()=>{var e;x("Remind me tomorrow to "),(e=He.current)==null||e.focus()}}];return n.jsxs(n.Fragment,{children:[n.jsx(an,{children:!a&&n.jsxs(bt.button,{type:"button",className:"ws-agent-fab",onClick:dt,"aria-label":`Open Jarvis (${Mt?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${Mt?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[n.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),n.jsx(on,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),r&&n.jsxs(bt.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!a,initial:!1,animate:a?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:a?"visible":"hidden"},children:[n.jsxs("div",{className:"ws-agent-stage",children:[a&&n.jsxs(n.Fragment,{children:[n.jsx("div",{className:"ws-agent-mentions is-left","aria-hidden":!le.length,children:le.filter((e,s)=>s%2===0).map(e=>n.jsx(Ot,{mention:e},e.kind+e.name))}),n.jsx("button",{type:"button",className:"ws-agent-figure","aria-label":_?"Stop talking":je?"Stop listening":xe?"Talk to Jarvis":"Jarvis",onClick:()=>{var e;if((e=q.current)!=null&&e.busy){fe(),xe&&we();return}xe&&!g&&we()},children:n.jsx(Tn,{state:Q==="blocked"?"error":f,levelRef:M,density:16e3,className:"absolute inset-0"})}),n.jsx("div",{className:"ws-agent-mentions is-right","aria-hidden":!le.length,children:le.filter((e,s)=>s%2===1).map(e=>n.jsx(Ot,{mention:e},e.kind+e.name))}),n.jsx("p",{className:"ws-agent-caption","aria-hidden":"true",children:D?D.words.slice(Math.max(0,D.shown-14),D.shown).map((e,s,o)=>n.jsxs("span",{children:[e," "]},D.shown-o.length+s)):null})]}),n.jsxs("header",{className:"ws-agent-head",children:[n.jsxs("div",{children:[n.jsx("b",{children:"Jarvis"}),n.jsxs("span",{"aria-live":"polite",children:[n.jsx("i",{className:"ws-agent-dot is-"+(Q==="blocked"?"error":f)}),Pn[Q]||(zn[f]??"Working")]})]}),n.jsxs("div",{className:"ws-agent-headbtns",children:[c&&n.jsx("button",{type:"button",className:"ws-agent-stop",onClick:()=>{d(!1),fe(),ne(!0)},"aria-label":"End the conversation",title:"Hands-free is on: I listen again after each reply. Tap to end.",children:"End"}),_&&n.jsxs("button",{type:"button",className:"ws-agent-stop",onClick:fe,"aria-label":"Stop talking",title:"Stop (Esc)",children:[n.jsx(vt,{size:11,fill:"currentColor"}),"Stop"]}),n.jsx("button",{type:"button",onClick:ht,"aria-pressed":ye,"aria-label":ye?"Stop reading replies aloud":"Read replies aloud",title:ye?"Voice on":"Voice off",children:ye?n.jsx(dn,{size:16}):n.jsx(fn,{size:16})}),n.jsx("button",{type:"button",onClick:()=>i(!1),"aria-label":"Close Jarvis",children:n.jsx(Ut,{size:16})})]})]})]}),n.jsxs("div",{className:"ws-agent-thread",ref:Ke,children:[!C.length&&n.jsxs("div",{className:"ws-agent-hello",children:[n.jsxs("p",{children:[n.jsxs("b",{children:["Hi ",t.userName.split(" ")[0],", I'm Jarvis."]})," ",t.aiReady?`Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you're on, and I remember your preferences.`:`I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes that you confirm.`]}),!t.aiReady&&n.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),xe&&n.jsx("p",{className:"ws-agent-note",children:`Tap me once and just talk: I answer, then listen again until you say "that's all", tap End, or go quiet. I stay open as you move around the CRM, and I can open pages for you.`}),n.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),C.map(e=>n.jsx("div",{className:"ws-agent-msg is-"+e.from+("type"in e?" is-"+e.type:""),children:e.from==="me"?n.jsx("p",{children:e.text}):n.jsx(Ln,{message:ee&&ee.id===e.id?{...e,text:ee.text}:e,liveText:(ee==null?void 0:ee.id)===e.id,onDraft:s=>te(`Draft a follow-up email to ${s}`),onOpenDraft:Ve,onAddTask:Je,onSkipTask:s=>v(o=>o.map(p=>p.id===s?{...p,done:"skipped"}:p)),onConfirm:$e,onPrompt:s=>te(s),pending:C.filter(s=>s.from==="agent"&&s.type==="action"&&s.group===e.id&&!s.done).length,onConfirmAll:async()=>{var s;for(const o of S.current)o.from==="agent"&&o.type==="action"&&o.group===e.id&&!o.done&&await((s=Ge.current.get(o.id))==null?void 0:s())},register:(s,o)=>{o?Ge.current.set(s,o):Ge.current.delete(s)},onCancel:s=>v(o=>o.map(p=>p.id===s?{...p,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:p))})},e.id)),g&&n.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]})]}),n.jsxs("div",{className:"ws-agent-chips",children:[Qe.map(e=>n.jsx("button",{type:"button",onClick:e.act,children:e.label},e.label)),!!C.length&&n.jsx("button",{type:"button",onClick:()=>{var e;(e=Me.current)==null||e.abort(),$.current++,fe(),H(!1),v([]),m([]),u("idle")},children:"Clear"})]}),n.jsxs("form",{className:"ws-agent-input",onSubmit:e=>{e.preventDefault(),te(R)},children:[n.jsx("textarea",{ref:He,rows:1,value:R,maxLength:2e3,placeholder:Q==="listening"?"Listening… tap ■ when you're done":Q==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:e=>De(e.target.value),onBlur:()=>{!g&&f==="listening"&&u("idle")},onKeyDown:e=>{e.key==="Enter"&&!e.shiftKey&&(e.preventDefault(),te(R))}}),xe&&n.jsx("button",{type:"button",className:"ws-agent-mic"+(je?" is-on":"")+(Q==="transcribing"?" is-busy":"")+(Q==="blocked"?" is-blocked":""),onClick:we,disabled:Q==="transcribing","aria-pressed":je,"aria-label":je?"Stop listening":Q==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:je?n.jsx(vt,{size:14}):Q==="blocked"?n.jsx(cn,{size:16}):n.jsx(un,{size:16})}),n.jsx("button",{type:"submit",disabled:!R.trim(),"aria-label":"Send to Jarvis",children:n.jsx(sn,{size:16})})]})]})]})}function Ot({mention:t}){const a=t.kind==="deal"?"Deal":t.kind==="task"?"Task":t.kind==="contact"?"Contact":"Lead";return n.jsxs("a",{className:"ws-agent-mention",href:t.url,children:[n.jsx("i",{children:a}),n.jsx("b",{children:t.name}),(t.detail||(t.label!==t.name?t.label.split(" · ").slice(1).join(" · "):""))&&n.jsx("small",{children:t.detail||t.label.split(" · ").slice(1).join(" · ")})]})}function Ln({message:t,liveText:a=!1,onDraft:i,onOpenDraft:c,onAddTask:d,onSkipTask:b,onConfirm:A,onCancel:r,onPrompt:T,pending:R=0,onConfirmAll:x,register:g}){const[H,f]=h.useState(t.type==="draft"?t.draft.subject:""),[u,C]=h.useState(t.type==="draft"?t.draft.body:""),[v,S]=h.useState(!1),[M,D]=h.useState(()=>t.type==="action"?Object.fromEntries(t.proposal.fields.map(m=>[m.name,String(m.value??"")])):{}),[X,_]=h.useState(!1),[V,ee]=h.useState(null),U=h.useRef(M);U.current=M;const G=h.useRef(!1),le=h.useCallback(async()=>{t.type!=="action"||t.done||G.current||t.proposal.fields.some(m=>m.required&&!String(U.current[m.name]??"").trim())||(G.current=!0,_(!0),ee(null),ee(await A(t,U.current)),G.current=!1,_(!1))},[t,A]);if(h.useEffect(()=>{if(!(t.type!=="action"||t.done||!g))return g(t.id,le),()=>g(t.id,null)},[t,g,le]),t.type==="action"){const m=t.proposal,w=m.fields.filter(E=>E.required&&!String(M[E.name]??"").trim()).map(E=>E.label);return t.done?n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard"+(t.done.ok?" is-done":" is-cancelled"),children:[t.done.ok?n.jsx(ft,{size:15}):n.jsx(Ut,{size:15}),n.jsxs("div",{children:[n.jsxs("b",{children:[m.title,m.lead?" · "+m.lead:""]}),n.jsx("small",{children:t.done.message})]})]}),t.done.ok&&t.done.url&&n.jsx("div",{className:"ws-agent-actions",children:n.jsxs("a",{className:"is-link",href:t.done.url,children:["Open",n.jsx(ot,{size:14})]})})]}):n.jsxs("form",{className:"ws-agent-act","data-group":t.group,onSubmit:E=>{E.preventDefault(),le()},children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"Change"}),n.jsx("b",{children:m.title}),m.lead&&(m.lead_url?n.jsx("a",{href:m.lead_url,children:m.lead}):n.jsx("em",{children:m.lead}))]}),m.fields.map(E=>n.jsxs("label",{className:E.type==="textarea"?"is-wide":"",children:[n.jsxs("span",{children:[E.label,E.required?" *":""]}),E.type==="select"?n.jsx("select",{value:M[E.name]??"",onChange:$=>D(N=>({...N,[E.name]:$.target.value})),children:(E.options??[]).map($=>n.jsx("option",{value:String($.value),children:$.label},String($.value)))}):E.type==="textarea"?n.jsx("textarea",{rows:3,value:M[E.name]??"",maxLength:5e3,onChange:$=>D(N=>({...N,[E.name]:$.target.value}))}):n.jsx("input",{type:E.type,inputMode:E.type==="number"?"decimal":void 0,min:E.type==="number"?0:void 0,step:E.type==="number"?"any":void 0,value:M[E.name]??"",maxLength:255,onChange:$=>D(N=>({...N,[E.name]:$.target.value}))})]},E.name))]}),V&&n.jsx("p",{className:"ws-agent-problem",role:"alert",children:V}),n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"submit",className:"is-primary",disabled:X||!!w.length,title:w.length?"Fill in: "+w.join(", "):void 0,children:X?"Saving…":"Confirm"}),n.jsx("button",{type:"button",onClick:()=>r(t.id),disabled:X,children:"Cancel"})]})]})}if(t.type==="brief")return n.jsxs("div",{className:"ws-agent-brief",children:[t.text&&n.jsx("p",{children:t.text}),t.sections.map(m=>n.jsxs("section",{children:[n.jsxs("h4",{children:[m.title," ",n.jsx("small",{children:m.items.length})]}),n.jsx("ul",{children:m.items.map((w,E)=>n.jsxs("li",{className:w.url?"":"is-plain",children:[w.url&&(!w.external||/^https?:\/\//i.test(w.url))?n.jsxs("a",{href:w.url,...w.external?{target:"_blank",rel:"noopener noreferrer nofollow"}:{},children:[n.jsx("b",{children:w.title}),n.jsx("small",{children:w.detail})]}):n.jsxs("div",{children:[n.jsx("b",{children:w.title}),n.jsx("small",{children:w.detail})]}),w.prompt?n.jsx("button",{type:"button",className:"ws-agent-do",onClick:()=>T(w.prompt),children:w.prompt_label||"Handle it"}):w.lead_id&&n.jsx("button",{type:"button",onClick:()=>i(w.title),title:"Draft a follow-up email",children:n.jsx(rn,{size:13})}),w.url&&n.jsx(ot,{size:13,"aria-hidden":"true"})]},E))}),m.actions&&m.actions.length>0&&n.jsx("div",{className:"ws-agent-oneTap",children:m.actions.map(w=>n.jsx("button",{type:"button",onClick:()=>T(w.prompt),children:w.label},w.label))})]},m.key))]});if(t.type==="draft"){const m=t.draft;return n.jsxs("div",{className:"ws-agent-draft",children:[t.text&&n.jsx("p",{children:t.text}),m.review_url&&n.jsx("p",{className:"ws-agent-note",children:"Saved to Jarvis drafts in your inbox. Nothing sends until you approve it."}),n.jsxs("div",{className:"ws-agent-mail",children:[n.jsxs("div",{children:[n.jsx("span",{children:"To"}),m.to?n.jsx("b",{children:m.to_name?`${m.to_name} <${m.to}>`:m.to}):n.jsxs("em",{children:["No email on file for ",m.lead]})]}),n.jsxs("label",{children:[n.jsx("span",{children:"Subject"}),n.jsx("input",{value:H,onChange:w=>f(w.target.value),maxLength:255})]}),n.jsx("textarea",{value:u,onChange:w=>C(w.target.value),rows:8,"aria-label":"Email body"})]}),n.jsxs("div",{className:"ws-agent-actions",children:[m.review_url&&H===m.subject&&u===m.body?n.jsxs("a",{className:"is-primary",href:m.review_url,children:["Review & send",n.jsx(ot,{size:14})]}):n.jsxs("button",{type:"button",className:"is-primary",onClick:()=>c({...m,subject:H,body:u}),children:["Review & send from lead",n.jsx(ot,{size:14})]}),n.jsxs("button",{type:"button",onClick:()=>{var w;(w=navigator.clipboard)==null||w.writeText(`Subject: ${H}

${u}`),S(!0),setTimeout(()=>S(!1),1600)},children:[v?n.jsx(ft,{size:14}):n.jsx(ln,{size:14}),v?"Copied":"Copy"]})]})]})}if(t.type==="task"){const m=t.task;return n.jsxs("div",{className:"ws-agent-task",children:[t.text&&n.jsx("p",{children:t.text}),n.jsxs("div",{className:"ws-agent-taskcard",children:[n.jsx(hn,{size:15}),n.jsxs("div",{children:[n.jsx("b",{children:m.title}),n.jsx("small",{children:[m.due?"Due "+new Date(m.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",m.lead].filter(Boolean).join(" · ")})]})]}),t.done?n.jsx("p",{className:"ws-agent-note",children:t.done==="added"?"Added to your tasks.":"Skipped."}):n.jsxs("div",{className:"ws-agent-actions",children:[n.jsx("button",{type:"button",className:"is-primary",onClick:()=>d(t),children:"Add task"}),n.jsx("button",{type:"button",onClick:()=>b(t.id),children:"Not now"})]})]})}return n.jsxs("div",{className:"ws-agent-answer",children:[t.type==="answer"&&t.steps&&t.steps.length>0&&n.jsxs("details",{className:"ws-agent-steps",children:[n.jsx("summary",{children:t.steps.length===1?t.steps[0]:`Did ${t.steps.length} things`}),n.jsx("ul",{children:t.steps.map((m,w)=>n.jsx("li",{children:m},w))})]}),a&&!t.text?n.jsxs("p",{className:"ws-agent-dots","aria-label":"Jarvis is talking",children:[n.jsx("span",{}),n.jsx("span",{}),n.jsx("span",{})]}):n.jsx("p",{className:a?"is-live":void 0,children:t.text}),R>1&&x&&n.jsxs("div",{className:"ws-agent-actions",children:[n.jsxs("button",{type:"button",className:"is-primary",onClick:x,children:[n.jsx(ft,{size:14}),"Confirm all ",R]}),n.jsx("small",{className:"ws-agent-note",children:"Or check and confirm each card below."})]})]})}const Ft=document.getElementById("ws-agent"),_t=document.getElementById("ws-agent-config");Ft&&_t&&tn.createRoot(Ft).render(n.jsx(Nn,{config:JSON.parse(_t.textContent||"{}")}));
